<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReceiveTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('can-receive-transfers');
    }

    public function rules(): array
    {
        return [
            'shelf_location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'destination_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ];
    }

    public function normalizedShelfLocation(): ?string
    {
        $value = $this->validated('shelf_location');
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function explicitDestinationBranchId(): ?int
    {
        $value = $this->validated('destination_branch_id');

        return $value !== null ? (int) $value : null;
    }
}
