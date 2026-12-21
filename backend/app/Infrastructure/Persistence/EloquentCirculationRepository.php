<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Models\Item;
use App\Models\Loan;
use App\Models\Reservation;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EloquentCirculationRepository implements CirculationRepositoryInterface
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function findItemByBarcode(string $barcode): ?array
    {
        $item = Item::where('barcode', $barcode)->first();

        return $item ? $this->mapItem($item) : null;
    }

    public function findItemByBarcodeForUpdate(string $barcode): ?array
    {
        $item = Item::where('barcode', $barcode)->lockForUpdate()->first();

        return $item ? $this->mapItem($item) : null;
    }

    public function findItemById(string|int $itemId): ?array
    {
        $item = Item::find($itemId);

        return $item ? $this->mapItem($item) : null;
    }

    public function findBorrowerById(string|int $userId): ?array
    {
        $user = User::select(['id', 'name', 'email', 'branch_id', 'dni', 'suspended_until'])->find($userId);

        return $user ? $this->mapBorrower($user) : null;
    }

    public function findBorrowerByIdentifier(string $identifier): ?array
    {
        $normalized = trim($identifier);
        if ($normalized === '') {
            return null;
        }

        $query = User::select(['id', 'name', 'email', 'branch_id', 'dni', 'suspended_until']);

        if (str_contains($normalized, '@')) {
            $user = $query->whereRaw('LOWER(email) = ?', [strtolower($normalized)])->first();
        } else {
            $user = $query->where('dni', $normalized)->first();
        }

        return $user ? $this->mapBorrower($user) : null;
    }

    private function mapBorrower(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'branch_id' => $user->branch_id,
            'dni' => $user->dni,
            'suspended_until' => $user->suspended_until?->toIso8601String(),
        ];
    }

    public function findLoanById(string|int $loanId): ?array
    {
        $loan = Loan::find($loanId);

        return $loan ? $this->mapLoan($loan) : null;
    }

    public function findActiveLoan(string|int $itemId, string|int $userId): ?array
    {
        $loan = Loan::where('item_id', $itemId)
            ->where('user_id', $userId)
            ->whereNull('returned_at')
            ->first();

        return $loan ? $this->mapLoan($loan) : null;
    }

    public function findActiveLoanByItemId(string|int $itemId): ?array
    {
        $loan = Loan::where('item_id', $itemId)
            ->whereNull('returned_at')
            ->lockForUpdate()
            ->latest('id')
            ->first();

        return $loan ? $this->mapLoan($loan) : null;
    }

    public function createLoan(array $loanData): array
    {
        $loan = Loan::create([
            'item_id' => $loanData['item_id'],
            'user_id' => $loanData['user_id'],
            'checkout_branch_id' => $loanData['checkout_branch_id'] ?? null,
            'return_branch_id' => $loanData['return_branch_id'] ?? null,
            'due_date' => $loanData['due_date'],
            'returned_at' => $loanData['returned_at'] ?? null,
        ]);

        return $this->mapLoan($loan);
    }

    public function markReturned(string|int $loanId, DateTimeInterface $returnedAt, string|int|null $returnBranchId = null): bool
    {
        $payload = [
            'returned_at' => $returnedAt->format('Y-m-d H:i:s'),
        ];

        if ($returnBranchId !== null) {
            $payload['return_branch_id'] = (int) $returnBranchId;
        }

        return Loan::where('id', $loanId)
            ->whereNull('returned_at')
            ->update($payload) === 1;
    }

    public function updateItemStatus(string|int $itemId, string $status): bool
    {
        return Item::where('id', $itemId)->update(['status' => $status]) > 0;
    }

    public function updateItemState(string|int $itemId, string $status, string|int|null $currentBranchId = null): bool
    {
        $payload = ['status' => $status];

        if ($currentBranchId !== null) {
            $payload['current_branch_id'] = (int) $currentBranchId;
        }

        return Item::where('id', $itemId)->update($payload) > 0;
    }

    public function transitionItemStatusFrom(string|int $itemId, string $expectedCurrentStatus, string $newStatus): bool
    {
        return Item::where('id', $itemId)
            ->where('status', $expectedCurrentStatus)
            ->update(['status' => $newStatus]) === 1;
    }

    public function suspendBorrowerUntil(string|int $userId, DateTimeInterface $suspendedUntil): bool
    {
        return User::where('id', $userId)
            ->update(['suspended_until' => $suspendedUntil->format('Y-m-d H:i:s')]) === 1;
    }

    public function createRepatriationTransfer(array $transferData): array
    {
        $now = now();
        $id = DB::table('transfers')->insertGetId([
            'item_id' => $transferData['item_id'],
            'origin_branch_id' => $transferData['origin_branch_id'],
            'destination_branch_id' => $transferData['destination_branch_id'],
            'user_id' => $transferData['user_id'] ?? null,
            'requested_by_user_id' => $transferData['requested_by_user_id'] ?? null,
            'status' => $transferData['status'] ?? 'in_transit',
            'reason' => $transferData['reason'] ?? 'repatriation',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $branchNames = DB::table('branches')
            ->whereIn('id', [(int) $transferData['origin_branch_id'], (int) $transferData['destination_branch_id']])
            ->pluck('name', 'id');

        $itemMeta = DB::table('items')
            ->leftJoin('manifestations', 'manifestations.id', '=', 'items.manifestation_id')
            ->leftJoin('expressions', 'expressions.id', '=', 'manifestations.expression_id')
            ->leftJoin('works', 'works.id', '=', 'expressions.work_id')
            ->where('items.id', (int) $transferData['item_id'])
            ->select(['items.barcode', 'items.shelf_location', 'works.title as work_title'])
            ->first();

        return [
            'id' => $id,
            'item_id' => (int) $transferData['item_id'],
            'barcode' => $itemMeta?->barcode,
            'shelf_location' => $itemMeta?->shelf_location,
            'work_title' => $itemMeta?->work_title,
            'origin_branch_id' => (int) $transferData['origin_branch_id'],
            'origin_branch_name' => $branchNames[(int) $transferData['origin_branch_id']] ?? null,
            'destination_branch_id' => (int) $transferData['destination_branch_id'],
            'destination_branch_name' => $branchNames[(int) $transferData['destination_branch_id']] ?? null,
            'user_id' => isset($transferData['user_id']) ? (int) $transferData['user_id'] : null,
            'requested_by_user_id' => isset($transferData['requested_by_user_id']) ? (int) $transferData['requested_by_user_id'] : null,
            'status' => $transferData['status'] ?? 'in_transit',
            'reason' => $transferData['reason'] ?? 'repatriation',
            'resolved_at' => null,
        ];
    }

    public function countUserActiveLoans(string|int $userId): int
    {
        return Loan::where('user_id', $userId)
            ->whereNull('returned_at')
            ->count();
    }

    public function hasActiveReservations(string|int $workId): bool
    {
        if (! Schema::hasTable('reservations')) {
            return false;
        }

        return DB::table('reservations')
            ->where('work_id', $workId)
            ->where('status', 'pending')
            ->exists();
    }

    public function getOldestPendingReservation(string|int $workId): ?array
    {
        if (! Schema::hasTable('reservations')) {
            return null;
        }

        $reservation = DB::table('reservations')
            ->where('work_id', $workId)
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->orderBy('id')
            ->first();

        return $reservation ? (array) $reservation : null;
    }

    public function assignItemToNextEligibleReservation(
        string|int $workId,
        string|int $itemId,
        DateTimeInterface $assignedAt,
        DateTimeInterface $expiresAt
    ): ?array {
        if (! Schema::hasTable('reservations')) {
            return null;
        }

        $candidates = Reservation::where('work_id', (int) $workId)
            ->where('status', 'pending')
            ->orderBy('created_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->with([
                'user:id,name,email,dni,suspended_until',
                'work:id,title,dewey',
                'pickupBranch:id,name',
            ])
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
                $item = Item::select(['id', 'barcode', 'shelf_location'])->find($itemId);

                return [
                    'id' => $candidate->id,
                    'work_id' => $candidate->work_id,
                    'work_title' => $candidate->work?->title,
                    'work_dewey' => $candidate->work?->dewey,
                    'user_id' => $candidate->user_id,
                    'borrower_name' => $candidate->user?->name,
                    'borrower_email' => $candidate->user?->email,
                    'borrower_dni' => $candidate->user?->dni,
                    'pickup_branch_id' => $candidate->pickup_branch_id,
                    'pickup_branch_name' => $candidate->pickupBranch?->name,
                    'item_id' => (int) $itemId,
                    'item_barcode' => $item?->barcode,
                    'item_shelf_location' => $item?->shelf_location,
                    'status' => 'ready',
                    'queue_position' => null,
                    'assigned_at' => $assignedAt->format(DateTimeInterface::ATOM),
                    'expires_at' => $expiresAt->format(DateTimeInterface::ATOM),
                    'cancelled_at' => null,
                    'reserved_at' => $candidate->created_at?->toIso8601String(),
                ];
            }
        }

        return null;
    }

    public function findReadyReservationForItemAndUser(
        string|int $itemId,
        string|int $userId,
        DateTimeInterface $now
    ): ?array {
        if (! Schema::hasTable('reservations')) {
            return null;
        }

        $reservation = Reservation::where('item_id', (int) $itemId)
            ->where('user_id', (int) $userId)
            ->where('status', 'ready')
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', $now->format('Y-m-d H:i:s'));
            })
            ->lockForUpdate()
            ->first();

        if (! $reservation) {
            return null;
        }

        return [
            'id' => $reservation->id,
            'work_id' => $reservation->work_id,
            'user_id' => $reservation->user_id,
            'item_id' => $reservation->item_id,
            'status' => $reservation->status,
            'expires_at' => $reservation->expires_at?->toIso8601String(),
        ];
    }

    public function markReservationFulfilled(string|int $reservationId): bool
    {
        if (! Schema::hasTable('reservations')) {
            return false;
        }

        return Reservation::where('id', (int) $reservationId)
            ->where('status', 'ready')
            ->update(['status' => 'fulfilled']) === 1;
    }

    private function mapItem(Item $item): array
    {
        $workId = DB::table('manifestations')
            ->join('expressions', 'expressions.id', '=', 'manifestations.expression_id')
            ->where('manifestations.id', $item->manifestation_id)
            ->value('expressions.work_id');

        return [
            'id' => $item->id,
            'manifestation_id' => $item->manifestation_id,
            'work_id' => $workId !== null ? (int) $workId : null,
            'home_branch_id' => $item->home_branch_id,
            'current_branch_id' => $item->current_branch_id,
            'branch_id' => $item->branch_id,
            'barcode' => $item->barcode,
            'shelf_location' => $item->shelf_location,
            'status' => $item->status,
        ];
    }

    private function mapLoan(Loan $loan): array
    {
        return [
            'id' => $loan->id,
            'item_id' => $loan->item_id,
            'user_id' => $loan->user_id,
            'checkout_branch_id' => $loan->checkout_branch_id,
            'return_branch_id' => $loan->return_branch_id,
            'due_date' => $loan->due_date?->format('Y-m-d'),
            'returned_at' => $loan->returned_at?->toIso8601String(),
            'created_at' => $loan->created_at?->toIso8601String(),
        ];
    }
}
