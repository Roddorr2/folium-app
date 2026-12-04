<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\CirculationRepositoryInterface;
use App\Models\Item;
use App\Models\Loan;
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

        if (! $user) {
            return null;
        }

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

    public function markReturned(string|int $loanId, DateTimeInterface $returnedAt): bool
    {
        return Loan::where('id', $loanId)
            ->whereNull('returned_at')
            ->update(['returned_at' => $returnedAt->format('Y-m-d H:i:s')]) === 1;
    }

    public function updateItemStatus(string|int $itemId, string $status): bool
    {
        return Item::where('id', $itemId)->update(['status' => $status]) > 0;
    }

    public function transitionItemStatusFrom(string|int $itemId, string $expectedCurrentStatus, string $newStatus): bool
    {
        return Item::where('id', $itemId)
            ->where('status', $expectedCurrentStatus)
            ->update(['status' => $newStatus]) === 1;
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

        return array_merge($transferData, [
            'id' => $id,
            'created_at' => $now->toIso8601String(),
        ]);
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
            ->first();

        return $reservation ? (array) $reservation : null;
    }

    private function mapItem(Item $item): array
    {
        return [
            'id' => $item->id,
            'manifestation_id' => $item->manifestation_id,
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
