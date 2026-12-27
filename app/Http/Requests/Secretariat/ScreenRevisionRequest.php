<?php

namespace App\Http\Requests\Secretariat;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScreenRevisionRequest extends FormRequest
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
            'action' => ['required', 'string', Rule::in(['dispatch_reviewers', 'fast_track_chair', 'return_incomplete'])],
            'notes' => ['nullable', 'required_if:action,return_incomplete', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'notes.required_if' => 'Screening remarks are required when returning an incomplete revision package to the researcher.',
        ];
    }
}
