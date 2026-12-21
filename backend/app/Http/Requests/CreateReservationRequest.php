<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CreateReservationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('create-reservation');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'work_id' => ['required', 'integer', 'exists:works,id'],
            'pickup_branch_id' => ['sometimes', 'nullable', 'integer', 'exists:branches,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_id.required' => 'Debes seleccionar una obra para reservar.',
            'work_id.exists' => 'La obra seleccionada no existe en el catálogo.',
            'pickup_branch_id.exists' => 'La sede de retiro seleccionada no existe.',
        ];
    }

    public function workId(): int
    {
        return (int) $this->validated('work_id');
    }

    public function pickupBranchId(): ?int
    {
        $value = $this->validated('pickup_branch_id');

        return $value !== null ? (int) $value : null;
    }
}
