<?php

namespace App\Http\Requests\Uploads;

use App\Enums\DocumentScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InitUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_active;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('original_filename')) {
            $this->merge([
                'original_filename' => trim((string) $this->input('original_filename')),
            ]);
        }

        if ($this->filled('extension')) {
            $this->merge([
                'extension' => strtolower(ltrim(trim((string) $this->input('extension')), '.')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxBytes = (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024);

        return [
            'original_filename' => ['required', 'string', 'max:255'],
            'size_bytes' => ['required', 'integer', 'min:1', "max:{$maxBytes}"],
            'mime_type' => ['nullable', 'string', 'max:255'],
            'extension' => ['nullable', 'string', 'max:20'],
            'document_requirement_id' => ['nullable', 'integer', 'exists:document_requirements,id'],
            'protocol_id' => ['nullable', 'integer', 'exists:protocols,id'],
            'slot_label' => ['nullable', 'string', 'max:255'],
            'role_scope' => ['nullable', 'string', Rule::in([
                DocumentScope::ResearcherSubmission->value,
                DocumentScope::OfficialReceipt->value,
                DocumentScope::ReviewerEvaluation->value,
            ])],
            'sha256' => ['nullable', 'string', 'size:64', 'regex:/^[a-fA-F0-9]{64}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxMb = (int) config('reo.uploads.max_file_size_mb', 25);

        return [
            'size_bytes.max' => "File size exceeds the {$maxMb} MB per-file limit.",
        ];
    }
}
