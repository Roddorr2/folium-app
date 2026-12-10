<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanReturnResource extends JsonResource
{
    /**
     * Transform the loan return payload into the standardized API contract (RF2.5 / US3-03 / US3-04).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'loan_id' => (int) data_get($this->resource, 'loan_id'),
            'item_id' => (int) data_get($this->resource, 'item_id'),
            'barcode' => data_get($this->resource, 'barcode'),
            'user_id' => data_get($this->resource, 'user_id') !== null
                ? (int) data_get($this->resource, 'user_id')
                : null,
            'due_date' => data_get($this->resource, 'due_date'),
            'returned_at' => data_get($this->resource, 'returned_at'),
            'status' => data_get($this->resource, 'status', 'returned'),
            'item_status' => data_get($this->resource, 'item_status'),
            'repatriation_required' => (bool) data_get($this->resource, 'repatriation_required', false),
            'receiving_branch_id' => data_get($this->resource, 'receiving_branch_id') !== null
                ? (int) data_get($this->resource, 'receiving_branch_id')
                : null,
            'home_branch_id' => data_get($this->resource, 'home_branch_id') !== null
                ? (int) data_get($this->resource, 'home_branch_id')
                : null,
            'overdue_days' => (int) data_get($this->resource, 'overdue_days', 0),
            'suspension_applied' => (bool) data_get($this->resource, 'suspension_applied', false),
            'suspended_until' => data_get($this->resource, 'suspended_until'),
            'transfer' => data_get($this->resource, 'transfer'),
        ];
    }
}
