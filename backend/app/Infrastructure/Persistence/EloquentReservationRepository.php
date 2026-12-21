<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\ReservationRepositoryInterface;
use App\Models\Branch;
use App\Models\Item;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Work;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class EloquentReservationRepository implements ReservationRepositoryInterface
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function listReservations(
        ?string $status = null,
        string|int|null $userId = null,
        string|int|null $branchId = null
    ): array {
        $query = Reservation::select([
            'id',
            'work_id',
            'user_id',
            'pickup_branch_id',
            'item_id',
            'status',
            'assigned_at',
            'expires_at',
            'cancelled_at',
            'created_at',
        ])->with([
            'work:id,title,dewey',
            'pickupBranch:id,name',
            'item:id,barcode,shelf_location',
            'user:id,name,email,dni',
        ])->orderByRaw("CASE status WHEN 'ready' THEN 0 WHEN 'pending' THEN 1 ELSE 2 END")
            ->orderBy('created_at')
            ->orderBy('id');

        if ($status !== null && $status !== '' && $status !== 'all') {
            if ($status === 'active') {
                $query->whereIn('status', ['pending', 'ready']);
            } else {
                $query->where('status', $status);
            }
        }

        if ($userId !== null) {
            $query->where('user_id', (int) $userId);
        }

        if ($branchId !== null) {
            $query->where('pickup_branch_id', (int) $branchId);
        }

        $reservations = $query->get();

        // Precompute FIFO queue positions for pending reservations in a single query
        $pendingWorkIds = $reservations
            ->where('status', 'pending')
            ->pluck('work_id')
            ->unique()
            ->values()
            ->all();

        $queuePositionMap = $this->buildQueuePositionMap($pendingWorkIds);

        return $reservations
            ->map(fn (Reservation $r) => $this->mapReservation($r, $queuePositionMap[$r->id] ?? null))
            ->all();
    }

    public function findById(string|int $reservationId): ?array
    {
        $reservation = Reservation::select([
            'id',
            'work_id',
            'user_id',
            'pickup_branch_id',
            'item_id',
            'status',
            'assigned_at',
            'expires_at',
            'cancelled_at',
            'created_at',
        ])->with([
            'work:id,title,dewey',
            'pickupBranch:id,name',
            'item:id,barcode,shelf_location',
            'user:id,name,email,dni',
        ])->find($reservationId);

        if (! $reservation) {
            return null;
        }

        $queuePosition = $reservation->status === 'pending'
            ? ($this->buildQueuePositionMap([$reservation->work_id])[$reservation->id] ?? null)
            : null;

        return $this->mapReservation($reservation, $queuePosition);
    }

    public function findByIdForUpdate(string|int $reservationId): ?array
    {
        $reservation = Reservation::where('id', $reservationId)->lockForUpdate()->first();
        if (! $reservation) {
            return null;
        }

        $reservation->load([
            'work:id,title,dewey',
            'pickupBranch:id,name',
            'item:id,barcode,shelf_location',
            'user:id,name,email,dni',
        ]);

        return $this->mapReservation($reservation, null);
    }

    public function workExists(string|int $workId): bool
    {
        return Work::where('id', (int) $workId)->exists();
    }

    public function branchExists(string|int $branchId): bool
    {
        return Branch::where('id', (int) $branchId)->exists();
    }

    public function findUserById(string|int $userId): ?array
    {
        $user = User::select(['id', 'name', 'email', 'dni', 'branch_id', 'suspended_until'])
            ->find($userId);

        if (! $user) {
            return null;
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'dni' => $user->dni,
            'branch_id' => $user->branch_id,
            'suspended_until' => $user->suspended_until?->toIso8601String(),
        ];
    }

    public function countAvailableItemsForWork(string|int $workId): int
    {
        return (int) DB::table('items')
            ->join('manifestations', 'manifestations.id', '=', 'items.manifestation_id')
            ->join('expressions', 'expressions.id', '=', 'manifestations.expression_id')
            ->where('expressions.work_id', (int) $workId)
            ->where('items.status', 'available')
            ->count();
    }

    public function userHasActiveReservationForWork(string|int $userId, string|int $workId): bool
    {
        return Reservation::where('user_id', (int) $userId)
            ->where('work_id', (int) $workId)
            ->whereIn('status', ['pending', 'ready'])
            ->exists();
    }

    public function countUserActiveReservations(string|int $userId): int
    {
        return Reservation::where('user_id', (int) $userId)
            ->whereIn('status', ['pending', 'ready'])
            ->count();
    }

    public function userHasActiveLoanForWork(string|int $userId, string|int $workId): bool
    {
        return Loan::where('loans.user_id', (int) $userId)
            ->whereNull('loans.returned_at')
            ->join('items', 'items.id', '=', 'loans.item_id')
            ->join('manifestations', 'manifestations.id', '=', 'items.manifestation_id')
            ->join('expressions', 'expressions.id', '=', 'manifestations.expression_id')
            ->where('expressions.work_id', (int) $workId)
            ->exists();
    }

    public function createReservation(array $data): array
    {
        $reservation = Reservation::create([
            'work_id' => (int) $data['work_id'],
            'user_id' => (int) $data['user_id'],
            'pickup_branch_id' => (int) $data['pickup_branch_id'],
            'item_id' => isset($data['item_id']) ? (int) $data['item_id'] : null,
            'status' => $data['status'] ?? 'pending',
            'assigned_at' => $data['assigned_at'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
        ]);

        return $this->findById($reservation->id) ?? $this->mapReservation($reservation, 1);
    }

    public function cancelReservation(string|int $reservationId, DateTimeInterface $cancelledAt): bool
    {
        return Reservation::where('id', (int) $reservationId)
            ->whereIn('status', ['pending', 'ready'])
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => $cancelledAt->format('Y-m-d H:i:s'),
            ]) === 1;
    }

    public function assignItemToNextEligibleReservation(
        string|int $workId,
        string|int $itemId,
        DateTimeInterface $assignedAt,
        DateTimeInterface $expiresAt
    ): ?array {
        $candidates = Reservation::where('work_id', (int) $workId)
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->with('user:id,suspended_until')
            ->get();

        foreach ($candidates as $candidate) {
            if ($candidate->user && $candidate->user->isSuspended()) {
                continue;
            }

            $updated = Reservation::where('id', $candidate->id)
                ->where('status', 'pending')
                ->update([
                    'status' => 'ready',
                    'item_id' => (int) $itemId,
                    'assigned_at' => $assignedAt->format('Y-m-d H:i:s'),
                    'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
                ]);

            if ($updated === 1) {
                return $this->findById($candidate->id);
            }
        }

        return null;
    }

    public function releaseItemToAvailable(string|int $itemId): bool
    {
        return Item::where('id', (int) $itemId)
            ->where('status', 'reserved')
            ->update(['status' => 'available']) === 1;
    }

    /**
     * Build map of reservation_id => 1-based FIFO position per work_id.
     *
     * @param  array<int, int>  $workIds
     * @return array<int, int>
     */
    private function buildQueuePositionMap(array $workIds): array
    {
        if (empty($workIds)) {
            return [];
        }

        $rows = Reservation::select(['id', 'work_id'])
            ->whereIn('work_id', $workIds)
            ->where('status', 'pending')
            ->orderBy('work_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $positions = [];
        $counters = [];
        foreach ($rows as $row) {
            $counters[$row->work_id] = ($counters[$row->work_id] ?? 0) + 1;
            $positions[$row->id] = $counters[$row->work_id];
        }

        return $positions;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapReservation(Reservation $reservation, ?int $queuePosition): array
    {
        $work = $reservation->relationLoaded('work') ? $reservation->work : null;
        $pickupBranch = $reservation->relationLoaded('pickupBranch') ? $reservation->pickupBranch : null;
        $item = $reservation->relationLoaded('item') ? $reservation->item : null;
        $user = $reservation->relationLoaded('user') ? $reservation->user : null;

        return [
            'id' => $reservation->id,
            'work_id' => $reservation->work_id,
            'work_title' => $work?->title,
            'work_dewey' => $work?->dewey,
            'user_id' => $reservation->user_id,
            'borrower_name' => $user?->name,
            'borrower_email' => $user?->email,
            'borrower_dni' => $user?->dni,
            'pickup_branch_id' => $reservation->pickup_branch_id,
            'pickup_branch_name' => $pickupBranch?->name,
            'item_id' => $reservation->item_id,
            'item_barcode' => $item?->barcode,
            'item_shelf_location' => $item?->shelf_location,
            'status' => $reservation->status,
            'queue_position' => $queuePosition,
            'assigned_at' => $reservation->assigned_at?->toIso8601String(),
            'expires_at' => $reservation->expires_at?->toIso8601String(),
            'cancelled_at' => $reservation->cancelled_at?->toIso8601String(),
            'reserved_at' => $reservation->created_at?->toIso8601String(),
        ];
    }
}
