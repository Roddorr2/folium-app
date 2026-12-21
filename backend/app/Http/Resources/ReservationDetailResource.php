<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservationDetailResource extends JsonResource
{
    /**
     * Detailed Reservation DTO including borrower identity (for staff queue and create/cancel responses).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = (new ReservationSummaryResource($this->resource))->resolve($request);
        $userId = data_get($this->resource, 'user_id');

        return array_merge($summary, [
            'borrower' => $userId !== null ? [
                'id' => (int) $userId,
                'name' => data_get($this->resource, 'borrower_name'),
                'email' => data_get($this->resource, 'borrower_email'),
                'dni' => data_get($this->resource, 'borrower_dni'),
            ] : null,
        ]);
    }
}
