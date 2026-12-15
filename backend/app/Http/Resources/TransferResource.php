<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferResource extends JsonResource
{
    /**
     * Transform the transfer payload into the standardized API contract (RF5.2 / RF5.3).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) (data_get($this->resource, 'id') ?? data_get($this->resource, 'transfer_id')),
            'item_id' => (int) data_get($this->resource, 'item_id'),
            'barcode' => data_get($this->resource, 'barcode'),
            'work_title' => data_get($this->resource, 'work_title'),
            'shelf_location' => data_get($this->resource, 'shelf_location'),
            'item_status' => data_get($this->resource, 'item_status'),
            'origin_branch_id' => data_get($this->resource, 'origin_branch_id') !== null
                ? (int) data_get($this->resource, 'origin_branch_id')
                : null,
            'origin_branch_name' => data_get($this->resource, 'origin_branch_name'),
            'destination_branch_id' => data_get($this->resource, 'destination_branch_id') !== null
                ? (int) data_get($this->resource, 'destination_branch_id')
                : null,
            'destination_branch_name' => data_get($this->resource, 'destination_branch_name'),
            'user_id' => data_get($this->resource, 'user_id') !== null
                ? (int) data_get($this->resource, 'user_id')
                : null,
            'requested_by_user_id' => data_get($this->resource, 'requested_by_user_id') !== null
                ? (int) data_get($this->resource, 'requested_by_user_id')
                : null,
            'requested_by_name' => data_get($this->resource, 'requested_by_name'),
            'status' => data_get($this->resource, 'status'),
            'reason' => data_get($this->resource, 'reason'),
            'resolved_at' => data_get($this->resource, 'resolved_at'),
            'created_at' => data_get($this->resource, 'created_at'),
        ];
    }
}
