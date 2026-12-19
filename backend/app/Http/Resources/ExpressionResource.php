<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpressionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'type' => $this->type,
            'revisionYear' => $this->revision_year !== null ? (int) $this->revision_year : null,
            'description' => $this->description,
            'language' => $this->whenLoaded('language', fn () => $this->language ? [
                'id' => (int) $this->language->id,
                'code' => (string) $this->language->code,
                'name' => (string) $this->language->name,
                'nativeName' => (string) $this->language->native_name,
            ] : null),
            'manifestations' => ManifestationResource::collection($this->whenLoaded('manifestations')),
        ];
    }
}
