<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Contracts\TransferRepositoryInterface;
use App\Models\Item;
use App\Models\Transfer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EloquentTransferRepository implements TransferRepositoryInterface
{
    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    public function listTransfers(?string $status = null, string|int|null $branchId = null): array
    {
        $query = Transfer::select([
            'id',
            'item_id',
            'origin_branch_id',
            'destination_branch_id',
            'user_id',
            'requested_by_user_id',
            'reported_by_user_id',
            'status',
            'reason',
            'resolved_at',
        ])->with([
            'item:id,manifestation_id,barcode,shelf_location,status',
            'item.manifestation:id,expression_id',
            'item.manifestation.expression:id,work_id',
            'item.manifestation.expression.work:id,title',
            'originBranch:id,name',
            'destinationBranch:id,name',
        ])->latest('id');

        if ($status !== null && $status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($branchId !== null) {
            $scopedBranchId = (int) $branchId;
            $query->where(function ($q) use ($scopedBranchId) {
                $q->where('origin_branch_id', $scopedBranchId)
                    ->orWhere('destination_branch_id', $scopedBranchId);
            });
        }

        return $query->get()->map(fn (Transfer $transfer) => $this->mapTransfer($transfer))->all();
    }

    public function createTransferRequest(array $transferData): array
    {
        $transfer = Transfer::create([
            'item_id' => $transferData['item_id'],
            'origin_branch_id' => $transferData['origin_branch_id'],
            'destination_branch_id' => $transferData['destination_branch_id'],
            'user_id' => $transferData['user_id'] ?? null,
            'requested_by_user_id' => $transferData['requested_by_user_id'] ?? null,
            'status' => $transferData['status'] ?? 'in_transit',
            'reason' => $transferData['reason'] ?? null,
            'resolved_at' => $transferData['resolved_at'] ?? null,
        ]);

        $transfer->load([
            'item:id,manifestation_id,barcode,shelf_location,status',
            'item.manifestation:id,expression_id',
            'item.manifestation.expression:id,work_id',
            'item.manifestation.expression.work:id,title',
            'originBranch:id,name',
            'destinationBranch:id,name',
            'requestedByUser:id,name',
            'reportedByUser:id,name',
        ]);

        return $this->mapTransfer($transfer);
    }

    public function updateTransferStatus(string|int $transferId, string $status): bool
    {
        return Transfer::where('id', $transferId)->update(['status' => $status]) > 0;
    }

    public function transitionTransferStatusFrom(
        string|int $transferId,
        string $expectedStatus,
        string $newStatus,
        ?string $resolvedAt = null
    ): bool {
        $payload = ['status' => $newStatus];
        if ($resolvedAt !== null) {
            $payload['resolved_at'] = $resolvedAt;
        }

        return Transfer::where('id', $transferId)
            ->where('status', $expectedStatus)
            ->update($payload) === 1;
    }

    public function updateTransferStatusWithAudit(string|int $transferId, string $status, array $auditData): bool
    {
        return Transfer::where('id', $transferId)
            ->whereIn('status', ['in_transit', 'pending'])
            ->update([
                'status' => $status,
                'reason' => $auditData['reason'] ?? null,
                'reported_by_user_id' => $auditData['reported_by_user_id'] ?? null,
                'resolved_at' => $auditData['resolved_at'] ?? now(),
            ]) === 1;
    }

    public function findById(string|int $transferId): ?array
    {
        $transfer = Transfer::select([
            'id',
            'item_id',
            'origin_branch_id',
            'destination_branch_id',
            'user_id',
            'requested_by_user_id',
            'reported_by_user_id',
            'status',
            'reason',
            'resolved_at',
        ])->with([
            'item:id,manifestation_id,barcode,shelf_location,status',
            'item.manifestation:id,expression_id',
            'item.manifestation.expression:id,work_id',
            'item.manifestation.expression.work:id,title',
            'originBranch:id,name',
            'destinationBranch:id,name',
            'requestedByUser:id,name',
            'reportedByUser:id,name',
        ])->find($transferId);

        return $transfer ? $this->mapTransfer($transfer) : null;
    }

    public function findByIdForUpdate(string|int $transferId): ?array
    {
        $transfer = Transfer::select([
            'id',
            'item_id',
            'origin_branch_id',
            'destination_branch_id',
            'user_id',
            'requested_by_user_id',
            'reported_by_user_id',
            'status',
            'reason',
            'resolved_at',
        ])->where('id', $transferId)->lockForUpdate()->first();

        if (! $transfer) {
            return null;
        }

        $transfer->load([
            'item:id,manifestation_id,barcode,shelf_location,status',
            'item.manifestation:id,expression_id',
            'item.manifestation.expression:id,work_id',
            'item.manifestation.expression.work:id,title',
            'originBranch:id,name',
            'destinationBranch:id,name',
            'requestedByUser:id,name',
            'reportedByUser:id,name',
        ]);

        return $this->mapTransfer($transfer);
    }

    public function findItemByIdForUpdate(string|int $itemId): ?array
    {
        $item = Item::where('id', $itemId)->lockForUpdate()->first();

        if (! $item) {
            return null;
        }

        return [
            'id' => $item->id,
            'manifestation_id' => $item->manifestation_id,
            'home_branch_id' => $item->home_branch_id,
            'current_branch_id' => $item->current_branch_id,
            'barcode' => $item->barcode,
            'shelf_location' => $item->shelf_location,
            'status' => $item->status,
        ];
    }

    public function transitionItemStatusFrom(string|int $itemId, string $expectedStatus, string $newStatus): bool
    {
        return Item::where('id', $itemId)
            ->where('status', $expectedStatus)
            ->update(['status' => $newStatus]) === 1;
    }

    public function updateItemBranchAndStatus(
        string|int $itemId,
        string|int $newBranchId,
        string $newStatus,
        ?string $shelfLocation = null
    ): bool {
        $payload = [
            'current_branch_id' => (int) $newBranchId,
            'status' => $newStatus,
        ];

        if ($shelfLocation !== null) {
            $payload['shelf_location'] = $shelfLocation;
        }

        return Item::where('id', $itemId)->update($payload) > 0;
    }

    /**
     * Cancel any pending/ready reservations linked to the lost item when reservations table is present.
     *
     * @return array<int, int|string>
     */
    public function cancelActiveReservationsForItem(string|int $itemId, string $reason): array
    {
        if (! Schema::hasTable('reservations') || ! Schema::hasColumn('reservations', 'item_id')) {
            return [];
        }

        $query = DB::table('reservations')
            ->where('item_id', $itemId)
            ->whereIn('status', ['pending', 'ready', 'assigned', 'active']);

        $affectedUserIds = $query->pluck('user_id')->filter()->unique()->values()->all();

        if (! empty($affectedUserIds)) {
            $update = ['status' => 'cancelled'];
            if (Schema::hasColumn('reservations', 'updated_at')) {
                $update['updated_at'] = now();
            }
            $query->update($update);
        }

        return $affectedUserIds;
    }

    /**
     * @return array<string, mixed>
     */
    private function mapTransfer(Transfer $transfer): array
    {
        $item = $transfer->relationLoaded('item') ? $transfer->item : null;
        $manifestation = $item && $item->relationLoaded('manifestation') ? $item->manifestation : null;
        $expression = $manifestation && $manifestation->relationLoaded('expression') ? $manifestation->expression : null;
        $work = $expression && $expression->relationLoaded('work') ? $expression->work : null;
        $originBranch = $transfer->relationLoaded('originBranch') ? $transfer->originBranch : null;
        $destinationBranch = $transfer->relationLoaded('destinationBranch') ? $transfer->destinationBranch : null;
        $requestedByUser = $transfer->relationLoaded('requestedByUser') ? $transfer->requestedByUser : null;
        $reportedByUser = $transfer->relationLoaded('reportedByUser') ? $transfer->reportedByUser : null;

        return [
            'id' => $transfer->id,
            'item_id' => $transfer->item_id,
            'barcode' => $item?->barcode,
            'shelf_location' => $item?->shelf_location,
            'item_status' => $item?->status,
            'work_title' => $work?->title,
            'origin_branch_id' => $transfer->origin_branch_id,
            'origin_branch_name' => $originBranch?->name,
            'destination_branch_id' => $transfer->destination_branch_id,
            'destination_branch_name' => $destinationBranch?->name,
            'user_id' => $transfer->user_id,
            'requested_by_user_id' => $transfer->requested_by_user_id,
            'requested_by_name' => $requestedByUser?->name,
            'reported_by_user_id' => $transfer->reported_by_user_id,
            'reported_by_name' => $reportedByUser?->name,
            'status' => $transfer->status,
            'reason' => $transfer->reason,
            'resolved_at' => $transfer->resolved_at?->toIso8601String(),
        ];
    }
}
