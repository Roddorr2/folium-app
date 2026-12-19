<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkDetailResource extends JsonResource
{
    /**
     * Full WEMI detail representation reserved strictly for GET /works/{id} and write responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $availableCount = 0;
        if ($this->relationLoaded('expressions')) {
            foreach ($this->expressions as $expression) {
                if (! $expression->relationLoaded('manifestations')) {
                    continue;
                }
                foreach ($expression->manifestations as $manifestation) {
                    if (! $manifestation->relationLoaded('items')) {
                        continue;
                    }
                    foreach ($manifestation->items as $item) {
                        if ($item->status === 'available') {
                            $availableCount++;
                        }
                    }
                }
            }
        }

        return [
            'id' => (int) $this->id,
            'title' => (string) $this->title,
            'abstract' => $this->abstract,
            'dewey' => $this->dewey,
            'nature' => $this->nature,
            'originalLanguage' => $this->original_language,
            'authors' => AuthorSummaryResource::collection($this->whenLoaded('authors')),
            'subjects' => SubjectSummaryResource::collection($this->whenLoaded('subjects')),
            'availableCount' => $availableCount,
            'expressions' => ExpressionResource::collection($this->whenLoaded('expressions')),
        ];
    }
}
