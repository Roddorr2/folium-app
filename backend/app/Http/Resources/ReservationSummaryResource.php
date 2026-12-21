<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationSummaryResource extends JsonResource
{
    /**
     * Lightweight Reservation summary for list rows and nested LoanReturnResource assignments.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $workId = data_get($this->resource, 'work_id');
        $pickupBranchId = data_get($this->resource, 'pickup_branch_id');
        $itemId = data_get($this->resource, 'item_id');

        return [
            'id' => (int) data_get($this->resource, 'id'),
            'status' => (string) data_get($this->resource, 'status'),
            'queuePosition' => data_get($this->resource, 'queue_position') !== null
                ? (int) data_get($this->resource, 'queue_position')
                : null,
            'work' => $workId !== null ? [
                'id' => (int) $workId,
                'title' => data_get($this->resource, 'work_title'),
                'dewey' => data_get($this->resource, 'work_dewey'),
            ] : null,
            'pickupBranch' => $pickupBranchId !== null ? [
                'id' => (int) $pickupBranchId,
                'name' => data_get($this->resource, 'pickup_branch_name'),
            ] : null,
            'assignedItem' => $itemId !== null ? [
                'id' => (int) $itemId,
                'barcode' => data_get($this->resource, 'item_barcode'),
                'shelfLocation' => data_get($this->resource, 'item_shelf_location'),
            ] : null,
            'assignedAt' => data_get($this->resource, 'assigned_at'),
            'expiresAt' => data_get($this->resource, 'expires_at'),
            'cancelledAt' => data_get($this->resource, 'cancelled_at'),
            'reservedAt' => data_get($this->resource, 'reserved_at'),
        ];
    }
}
