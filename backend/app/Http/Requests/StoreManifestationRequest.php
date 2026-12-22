<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreManifestationRequest extends FormRequest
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
            'format' => ['required', 'string', 'max:150'],
            'isbn' => ['sometimes', 'nullable', 'string', 'max:50'],
            'publisher' => ['sometimes', 'nullable', 'string', 'max:255'],
            'publication_year' => ['sometimes', 'nullable', 'integer', 'min:1000', 'max:'.((int) date('Y') + 5)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'format.required' => 'El formato físico o digital de la edición es obligatorio.',
        ];
    }
}
