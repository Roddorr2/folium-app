<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserSummaryResource extends JsonResource
{
    /**
     * Lightweight User summary for GET /api/v1/users table rows.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'shortName' => self::resolveShortName((string) $this->name),
            'initials' => self::resolveInitials((string) $this->name),
            'email' => (string) $this->email,
            'dni' => $this->dni,
            'isSuspended' => $this->isSuspended(),
            'role' => $this->whenLoaded('role', fn () => (new RoleSummaryResource($this->role))->withoutDescription()->resolve($request)),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? [
                'id' => (int) $this->branch->id,
                'name' => (string) $this->branch->name,
            ] : null),
        ];
    }

    public static function resolveShortName(string $name): string
    {
        $segments = preg_split('/\s+/', trim($name));
        if ($segments && count($segments) > 1) {
            return $segments[0].' '.strtoupper(substr($segments[1], 0, 1)).'.';
        }

        return $segments[0] ?? '';
    }

    public static function resolveInitials(string $name): string
    {
        $segments = preg_split('/\s+/', trim($name));
        if ($segments && count($segments) >= 2) {
            return strtoupper(substr($segments[0], 0, 1).substr($segments[1], 0, 1));
        }

        return strtoupper(substr($segments[0] ?? 'U', 0, 1));
    }
}
