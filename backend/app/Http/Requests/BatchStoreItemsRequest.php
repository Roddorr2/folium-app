<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BatchStoreItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && Gate::forUser($user)->allows('manage-catalog');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'shelf_location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'prefix' => ['sometimes', 'nullable', 'string', 'max:12'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'branch_id.required' => 'La sede física es obligatoria para el alta masiva de ejemplares.',
            'branch_id.exists' => 'La sede seleccionada no existe en la red.',
            'quantity.required' => 'Debes indicar la cantidad de ejemplares del lote.',
            'quantity.min' => 'El lote debe contener al menos 1 ejemplar.',
            'quantity.max' => 'El lote no puede exceder 50 ejemplares por operación.',
        ];
    }
}
