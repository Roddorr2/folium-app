<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransferSummaryResource extends JsonResource
{
    /**
     * Lightweight Transfer summary for GET /api/v1/transfers and nested return repatriations.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $originId = data_get($this->resource, 'origin_branch_id');
        $destinationId = data_get($this->resource, 'destination_branch_id');

        return [
            'id' => (int) (data_get($this->resource, 'id') ?? data_get($this->resource, 'transfer_id')),
            'itemId' => (int) data_get($this->resource, 'item_id'),
            'barcode' => data_get($this->resource, 'barcode'),
            'workTitle' => data_get($this->resource, 'work_title'),
            'shelfLocation' => data_get($this->resource, 'shelf_location'),
            'originBranch' => $originId !== null ? [
                'id' => (int) $originId,
                'name' => data_get($this->resource, 'origin_branch_name'),
            ] : null,
            'destinationBranch' => $destinationId !== null ? [
                'id' => (int) $destinationId,
                'name' => data_get($this->resource, 'destination_branch_name'),
            ] : null,
            'status' => (string) data_get($this->resource, 'status'),
            'reason' => data_get($this->resource, 'reason'),
            'resolvedAt' => data_get($this->resource, 'resolved_at'),
        ];
    }
}
