<?php

namespace App\Http\Requests\Secretariat;

use Illuminate\Foundation\Http\FormRequest;

class FlagIncompleteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSecretariat() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:5', 'max:5000'],
            'missing_requirement_ids' => ['nullable', 'array'],
            'missing_requirement_ids.*' => ['integer', 'exists:document_requirements,id'],
        ];
    }
}
