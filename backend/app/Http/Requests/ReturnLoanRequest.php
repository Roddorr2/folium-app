<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReturnLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('can-return-loans');
    }

    public function rules(): array
    {
        return [
            'barcode' => ['required', 'string', 'max:255'],
            'receiving_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ];
    }

    public function normalizedBarcode(): string
    {
        return trim((string) $this->validated('barcode'));
    }

    public function resolveReceivingBranchId(): ?int
    {
        $explicit = $this->validated('receiving_branch_id');
        if ($explicit !== null) {
            return (int) $explicit;
        }

        $userBranchId = $this->user()?->branch_id;

        return $userBranchId !== null ? (int) $userBranchId : null;
    }
}
