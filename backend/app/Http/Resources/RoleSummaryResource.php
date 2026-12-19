<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleSummaryResource extends JsonResource
{
    private bool $includeDescription = true;

    public function withoutDescription(): static
    {
        $this->includeDescription = false;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        if (is_null($this->resource)) {
            $payload = [
                'id' => 0,
                'key' => 'reader',
                'displayName' => 'Lector Registrado',
                'shortLabel' => 'Lector',
                'badgeVariant' => 'stone',
            ];

            if ($this->includeDescription) {
                $payload['description'] = null;
            }

            return $payload;
        }

        $key = (string) ($this->name ?? 'reader');

        $payload = [
            'id' => (int) ($this->id ?? 0),
            'key' => $key,
            'displayName' => (string) ($this->display_name ?? ucfirst($key)),
            'shortLabel' => (string) ($this->short_label ?? $this->resolveShortLabel($key)),
            'badgeVariant' => (string) ($this->badge_variant ?? $this->resolveBadgeVariant($key)),
        ];

        if ($this->includeDescription) {
            $payload['description'] = $this->description ?? null;
        }

        return $payload;
    }

    private function resolveShortLabel(string $key): string
    {
        return match ($key) {
            'admin' => 'Admin',
            'cataloger' => 'Catalogador',
            'librarian' => 'Bibliotecario',
            'network_librarian' => 'Bib. de Red',
            'curator' => 'Curador',
            'archivist' => 'Archivero',
            default => ucfirst($key),
        };
    }

    private function resolveBadgeVariant(string $key): string
    {
        return match ($key) {
            'admin' => 'forest',
            'cataloger' => 'emerald',
            'librarian' => 'copper',
            'network_librarian' => 'crimson',
            default => 'stone',
        };
    }
}
