<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ManifestationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'isbn' => $this->isbn,
            'publisher' => $this->publisher,
            'publicationYear' => $this->publication_year !== null ? (int) $this->publication_year : null,
            'format' => (string) $this->format,
            'items' => ItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
