<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\DocumentRequirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        $rawSlug = is_string($this->slug) ? trim($this->slug) : null;

        $this->merge([
            'name' => is_string($this->name) ? trim($this->name) : $this->name,
            'slug' => $rawSlug ? Str::slug($rawSlug) : null,
            'description' => is_string($this->description) ? (trim($this->description) ?: null) : $this->description,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var DocumentRequirement|null $requirement */
        $requirement = $this->route('requirement');

        $allowedFileTypes = array_keys(config('reo.uploads.allowed_extensions_by_type', [
            'PDF' => ['pdf'],
            'Word' => ['doc', 'docx'],
            'Others' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            'PDF,Others' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ]));

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('document_requirements', 'slug')->ignore($requirement?->id),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'file_type' => ['required', 'string', Rule::in($allowedFileTypes)],
            'is_mandatory' => ['nullable', 'boolean'],
            'is_multiple' => ['nullable', 'boolean'],
            'is_viewable_for_reviewer' => ['nullable', 'boolean'],
            'is_downloadable_for_reviewer' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
