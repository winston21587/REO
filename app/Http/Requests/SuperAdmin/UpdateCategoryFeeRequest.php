<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\ResearchCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryFeeRequest extends FormRequest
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
            'classification' => is_string($this->classification) ? trim($this->classification) : $this->classification,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ResearchCategory|null $category */
        $category = $this->route('category');

        return [
            'classification' => ['required', 'string', Rule::in(StoreCategoryFeeRequest::CLASSIFICATIONS)],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('research_categories', 'name')
                    ->where(fn ($query) => $query->where('classification', (string) $this->input('classification')))
                    ->ignore($category?->id),
            ],
            'fee' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
