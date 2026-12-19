<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'barcode' => (string) $this->barcode,
            'shelfLocation' => $this->shelf_location,
            'status' => (string) $this->status,
            'homeBranchId' => $this->home_branch_id !== null ? (int) $this->home_branch_id : null,
            'currentBranch' => $this->whenLoaded('currentBranch', fn () => $this->currentBranch ? [
                'id' => (int) $this->currentBranch->id,
                'name' => (string) $this->currentBranch->name,
            ] : null),
        ];
    }
}
