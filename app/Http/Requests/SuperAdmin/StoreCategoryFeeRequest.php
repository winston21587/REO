<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryFeeRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const CLASSIFICATIONS = [
        'Course Requirement',
        'Funded Research',
        'Other',
    ];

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
        return [
            'classification' => ['required', 'string', Rule::in(self::CLASSIFICATIONS)],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('research_categories', 'name')
                    ->where(fn ($query) => $query->where('classification', (string) $this->input('classification'))),
            ],
            'fee' => ['required', 'numeric', 'min:0', 'max:9999999.99'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
