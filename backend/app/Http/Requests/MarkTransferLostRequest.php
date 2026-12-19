<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class MarkTransferLostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('manage-transfers');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Debes indicar el motivo de la incidencia o extravío en transporte.',
            'reason.min' => 'El motivo del extravío debe tener al menos 5 caracteres.',
            'reason.max' => 'El motivo del extravío no puede exceder los 500 caracteres.',
        ];
    }

    public function normalizedReason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
