<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'city' => $this->city,
            'address' => $this->address,
            'phone' => $this->phone,
            'itemsCount' => isset($this->items_count) ? (int) $this->items_count : 0,
        ];
    }
}
