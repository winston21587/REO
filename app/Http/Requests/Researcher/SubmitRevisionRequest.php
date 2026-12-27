<?php

namespace App\Http\Requests\Researcher;

use Illuminate\Foundation\Http\FormRequest;

class SubmitRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_active && $this->user()->isResearcher();
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('researcher_notes', $this->input('revision_message'));

        $this->merge([
            'researcher_notes' => is_string($notes) && trim($notes) !== '' ? trim($notes) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'researcher_notes' => ['nullable', 'string', 'max:5000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ];
    }
}
