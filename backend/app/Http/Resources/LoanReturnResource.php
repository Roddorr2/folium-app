<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanReturnResource extends JsonResource
{
    /**
     * Standardized camelCase loan return contract (RF2.5 / US3-03 / US3-04).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $transfer = data_get($this->resource, 'transfer');
        $assignedReservation = data_get($this->resource, 'assigned_reservation');

        return [
            'loanId' => (int) data_get($this->resource, 'loan_id'),
            'itemId' => (int) data_get($this->resource, 'item_id'),
            'barcode' => data_get($this->resource, 'barcode'),
            'dueDate' => data_get($this->resource, 'due_date'),
            'returnedAt' => data_get($this->resource, 'returned_at'),
            'status' => (string) data_get($this->resource, 'status', 'returned'),
            'itemStatus' => data_get($this->resource, 'item_status'),
            'repatriationRequired' => (bool) data_get($this->resource, 'repatriation_required', false),
            'receivingBranchId' => data_get($this->resource, 'receiving_branch_id') !== null
                ? (int) data_get($this->resource, 'receiving_branch_id')
                : null,
            'homeBranchId' => data_get($this->resource, 'home_branch_id') !== null
                ? (int) data_get($this->resource, 'home_branch_id')
                : null,
            'overdueDays' => (int) data_get($this->resource, 'overdue_days', 0),
            'suspensionApplied' => (bool) data_get($this->resource, 'suspension_applied', false),
            'suspendedUntil' => data_get($this->resource, 'suspended_until'),
            'transfer' => is_array($transfer)
                ? (new TransferSummaryResource($transfer))->resolve($request)
                : null,
            'assignedReservation' => is_array($assignedReservation)
                ? (new ReservationDetailResource($assignedReservation))->resolve($request)
                : null,
        ];
    }
}
