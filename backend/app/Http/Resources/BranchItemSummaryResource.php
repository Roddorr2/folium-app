<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchItemSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $manifestation = $this->relationLoaded('manifestation') ? $this->manifestation : null;
        $expression = $manifestation && $manifestation->relationLoaded('expression') ? $manifestation->expression : null;
        $work = $expression && $expression->relationLoaded('work') ? $expression->work : null;

        return [
            'id' => (int) $this->id,
            'barcode' => (string) $this->barcode,
            'shelfLocation' => $this->shelf_location,
            'status' => (string) $this->status,
            'workId' => $work ? (int) $work->id : null,
            'workTitle' => $work?->title,
            'format' => $manifestation?->format,
        ];
    }
}
