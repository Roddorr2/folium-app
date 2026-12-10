<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
{
    /**
     * Transform the loan checkout payload into the standardized API contract.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $borrower = data_get($this->resource, 'borrower');

        return [
            'id' => (int) data_get($this->resource, 'id'),
            'item_id' => (int) data_get($this->resource, 'item_id'),
            'barcode' => data_get($this->resource, 'barcode'),
            'user_id' => (int) data_get($this->resource, 'user_id'),
            'borrower' => is_array($borrower) ? [
                'id' => (int) ($borrower['id'] ?? data_get($this->resource, 'user_id')),
                'name' => $borrower['name'] ?? null,
                'email' => $borrower['email'] ?? null,
                'dni' => $borrower['dni'] ?? null,
            ] : null,
            'checkout_branch_id' => data_get($this->resource, 'checkout_branch_id') !== null
                ? (int) data_get($this->resource, 'checkout_branch_id')
                : null,
            'due_date' => data_get($this->resource, 'due_date'),
            'returned_at' => data_get($this->resource, 'returned_at'),
            'item_status' => data_get($this->resource, 'item_status', 'loaned'),
            'created_at' => data_get($this->resource, 'created_at'),
        ];
    }
}
