<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\College;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCollegeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'code' => is_string($this->code) ? strtoupper(trim($this->code)) : $this->code,
            'color_assign' => is_string($this->color_assign) ? (trim($this->color_assign) ?: null) : $this->color_assign,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var College|null $college */
        $college = $this->route('college');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('colleges', 'name')->ignore($college?->id)],
            'code' => ['required', 'string', 'max:20', Rule::unique('colleges', 'code')->ignore($college?->id)],
            'color_assign' => ['nullable', 'string', 'max:32', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
