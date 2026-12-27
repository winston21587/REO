<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $mustChange = (bool) $this->user()?->require_password_change;

        $currentPasswordRules = $mustChange
            ? ['nullable', 'string', 'current_password']
            : ['required', 'string', 'current_password'];

        return [
            'current_password' => $currentPasswordRules,
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ];
    }
}
