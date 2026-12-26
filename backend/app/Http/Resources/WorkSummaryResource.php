<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkSummaryResource extends JsonResource
{
    /**
     * Lightweight Work summary for OPAC cards and Staff cataloging tables (excludes abstract & nested WEMI trees).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $authors = $this->relationLoaded('authors')
            ? $this->authors->pluck('name')->values()->all()
            : [];

        $subjects = $this->relationLoaded('subjects')
            ? $this->subjects->pluck('name')->values()->all()
            : [];

        $branchAvailability = array_values(array_map(
            static fn (array $entry): array => [
                'branchId' => (int) $entry['branchId'],
                'branchName' => (string) $entry['branchName'],
                'availableCount' => (int) $entry['availableCount'],
            ],
            is_array($this->branch_availability ?? null) ? $this->branch_availability : []
        ));

        return [
            'id' => (int) $this->id,
            'title' => (string) $this->title,
            'dewey' => $this->dewey,
            'nature' => $this->nature,
            'originalLanguage' => $this->original_language,
            'authors' => $authors,
            'subjects' => $subjects,
            'availableCount' => (int) ($this->available_count ?? 0),
            'totalItemsCount' => (int) ($this->total_items_count ?? 0),
            'manifestationsCount' => (int) ($this->manifestations_count ?? 0),
            'primaryIsbn' => $this->primary_isbn ?: null,
            'branchAvailability' => $branchAvailability,
        ];
    }
}
