<?php

namespace App\Http\Requests\Researcher;

use App\Models\ResearchCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CorrectCvClassificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_active && $this->user()->isResearcher();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'project_type' => $this->filled('project_type') ? trim((string) $this->input('project_type')) : null,
            'adviser_name' => $this->filled('adviser_name') ? trim((string) $this->input('adviser_name')) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'project_type' => ['nullable', 'string', 'max:64'],
            'research_category_id' => ['required', 'integer', 'exists:research_categories,id'],
            'adviser_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if (! $this->filled('research_category_id')) {
                return;
            }

            $category = ResearchCategory::where('is_active', true)
                ->find((int) $this->input('research_category_id'));

            if (! $category) {
                $v->errors()->add('research_category_id', 'Selected research category is invalid or no longer active.');

                return;
            }

            if ($this->filled('project_type') && strcasecmp((string) $this->input('project_type'), $category->classification) !== 0) {
                $v->errors()->add('project_type', 'Project classification must match the selected research category.');
            }

            if ($category->classification === 'Course Requirement' && blank($this->input('adviser_name'))) {
                $v->errors()->add('adviser_name', 'Adviser name is required when selecting a Course Requirement category.');
            }
        });
    }
}
