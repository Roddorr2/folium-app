<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $borrower = data_get($this->resource, 'borrower');

        return [
            'id' => (int) data_get($this->resource, 'id'),
            'itemId' => (int) data_get($this->resource, 'item_id'),
            'barcode' => data_get($this->resource, 'barcode'),
            'checkoutBranchId' => data_get($this->resource, 'checkout_branch_id') !== null
                ? (int) data_get($this->resource, 'checkout_branch_id')
                : null,
            'dueDate' => data_get($this->resource, 'due_date'),
            'returnedAt' => data_get($this->resource, 'returned_at'),
            'itemStatus' => (string) data_get($this->resource, 'item_status', 'loaned'),
            'borrower' => is_array($borrower) ? [
                'id' => (int) ($borrower['id'] ?? data_get($this->resource, 'user_id')),
                'name' => $borrower['name'] ?? null,
                'email' => $borrower['email'] ?? null,
                'dni' => $borrower['dni'] ?? null,
            ] : null,
        ];
    }
}
