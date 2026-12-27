<?php

namespace App\Http\Requests\Researcher;

use App\Enums\DocumentScope;
use App\Models\ResearchCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProtocolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && $this->user()->is_active
            && $this->user()->isResearcher()
            && $this->user()->researcher !== null;
    }

    protected function prepareForValidation(): void
    {
        $idempotencyKey = $this->header('Idempotency-Key') ?: $this->input('idempotency_key');

        $this->merge([
            'study_title' => trim((string) $this->input('study_title', '')),
            'research_type' => trim((string) $this->input('research_type', '')),
            'adviser_name' => $this->filled('adviser_name') ? trim((string) $this->input('adviser_name')) : null,
            'or_number' => $this->filled('or_number') ? trim((string) $this->input('or_number')) : null,
            'idempotency_key' => is_string($idempotencyKey) && trim($idempotencyKey) !== ''
                ? trim($idempotencyKey)
                : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxFiles = (int) config('reo.uploads.max_files_per_submission', 20);

        return [
            'study_title' => ['required', 'string', 'min:5', 'max:500'],
            'research_category_id' => ['required', 'integer', 'exists:research_categories,id'],
            'project_type' => ['nullable', 'string', 'max:64'],
            'research_type' => ['required', 'string', 'max:100'],
            'adviser_name' => ['nullable', 'string', 'max:255'],
            'or_number' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'staged_uploads' => ['required', 'array', 'min:1', "max:{$maxFiles}"],
            'staged_uploads.*.token' => ['required', 'string', 'uuid'],
            'staged_uploads.*.document_requirement_id' => ['nullable', 'integer', 'exists:document_requirements,id'],
            'staged_uploads.*.role_scope' => ['nullable', 'string', Rule::in([
                DocumentScope::ResearcherSubmission->value,
                DocumentScope::OfficialReceipt->value,
            ])],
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
                $v->errors()->add('research_category_id', 'Selected research category is invalid or inactive.');

                return;
            }

            if ($this->filled('project_type') && strcasecmp((string) $this->input('project_type'), $category->classification) !== 0) {
                $v->errors()->add('project_type', 'Project classification does not match the selected research category.');
            }

            if ($category->classification === 'Course Requirement' && blank($this->input('adviser_name'))) {
                $v->errors()->add('adviser_name', 'Adviser name is required for Course Requirement studies.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'staged_uploads.required' => 'Please attach all mandatory protocol documents before submitting.',
            'staged_uploads.min' => 'At least one uploaded protocol document is required.',
        ];
    }
}
