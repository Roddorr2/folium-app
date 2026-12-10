<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\DTOs\IssueLoanDTO;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class IssueLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('can-issue-loans');
    }

    public function rules(): array
    {
        return [
            'barcode' => ['required', 'string', 'max:255'],
            'borrower_identifier' => ['required', 'string', 'max:255'],
        ];
    }

    public function toDTO(): IssueLoanDTO
    {
        return new IssueLoanDTO(
            barcode: trim((string) $this->validated('barcode')),
            borrowerIdentifier: trim((string) $this->validated('borrower_identifier'))
        );
    }
}
