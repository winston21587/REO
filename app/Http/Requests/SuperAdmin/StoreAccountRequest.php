<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => is_string($this->first_name) ? trim($this->first_name) : $this->first_name,
            'middle_name' => is_string($this->middle_name) ? (trim($this->middle_name) ?: null) : $this->middle_name,
            'last_name' => is_string($this->last_name) ? trim($this->last_name) : $this->last_name,
            'email' => is_string($this->email) ? strtolower(trim($this->email)) : $this->email,
            'title' => is_string($this->title) ? (trim($this->title) ?: null) : $this->title,
            'position_label' => is_string($this->position_label) ? (trim($this->position_label) ?: null) : $this->position_label,
            'expertise' => is_string($this->expertise) ? (trim($this->expertise) ?: null) : $this->expertise,
            'affiliation' => is_string($this->affiliation) ? (trim($this->affiliation) ?: null) : $this->affiliation,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'role' => [
                'required',
                'string',
                Rule::in([
                    UserRole::Admin->value,
                    UserRole::Chair->value,
                    UserRole::Reviewer->value,
                    UserRole::SuperAdmin->value,
                ]),
            ],
            'title' => ['nullable', 'string', 'max:100'],
            'position_label' => ['nullable', 'string', 'max:150'],
            'expertise' => ['nullable', 'string', 'max:1000'],
            'affiliation' => ['nullable', 'string', 'max:255'],
            'show_researcher_identity' => ['nullable', 'boolean'],
            'is_available' => ['nullable', 'boolean'],
        ];
    }
}
