<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserDetailResource extends JsonResource
{
    /**
     * Detailed User representation for auth profile and user create/update responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'shortName' => UserSummaryResource::resolveShortName((string) $this->name),
            'initials' => UserSummaryResource::resolveInitials((string) $this->name),
            'email' => (string) $this->email,
            'dni' => $this->dni,
            'isSuspended' => $this->isSuspended(),
            'suspendedUntil' => $this->suspended_until?->toIso8601String(),
            'role' => $this->whenLoaded('role', fn () => (new RoleSummaryResource($this->role))->resolve($request)),
            'branch' => $this->whenLoaded('branch', fn () => $this->branch ? [
                'id' => (int) $this->branch->id,
                'name' => (string) $this->branch->name,
                'city' => $this->branch->city,
                'address' => $this->branch->address,
            ] : null),
        ];
    }
}
