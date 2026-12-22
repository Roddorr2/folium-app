<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreItemRequest extends FormRequest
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
            'barcode' => ['sometimes', 'nullable', 'string', 'max:80', 'unique:items,barcode'],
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
            'branch_id.required' => 'La sede física (branch_id) es obligatoria para registrar un ejemplar.',
            'branch_id.exists' => 'La sede seleccionada no existe en la red.',
            'barcode.unique' => 'El código de barras ingresado ya se encuentra registrado en otro ejemplar.',
        ];
    }
}
