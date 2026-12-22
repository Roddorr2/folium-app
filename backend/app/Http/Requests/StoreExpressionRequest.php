<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreExpressionRequest extends FormRequest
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
            'language_id' => ['required', 'integer', 'exists:languages,id'],
            'type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'revision_year' => ['sometimes', 'nullable', 'integer', 'min:1000', 'max:'.((int) date('Y') + 5)],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'language_id.required' => 'Debes seleccionar el idioma de la expresión.',
            'language_id.exists' => 'El idioma seleccionado no existe.',
        ];
    }
}
