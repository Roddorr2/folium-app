<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\DTOs\InitiateTransferDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class InitiateTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('initiate-transfer');
    }

    public function rules(): array
    {
        return [
            'item_id' => ['required', 'integer', 'min:1'],
            'origin_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
            'destination_branch_id' => ['required', 'integer', 'exists:branches,id'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function toDTO(): InitiateTransferDTO
    {
        $reason = $this->validated('reason') ?? $this->validated('note');
        $origin = $this->validated('origin_branch_id');

        return new InitiateTransferDTO(
            itemId: (int) $this->validated('item_id'),
            originBranchId: $origin !== null ? (int) $origin : null,
            destinationBranchId: (int) $this->validated('destination_branch_id'),
            reason: $reason !== null ? trim((string) $reason) : null
        );
    }
}
