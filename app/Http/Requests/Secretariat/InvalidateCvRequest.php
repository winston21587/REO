<?php

namespace App\Http\Requests\Secretariat;

use Illuminate\Foundation\Http\FormRequest;

class InvalidateCvRequest extends FormRequest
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
            'remarks' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
