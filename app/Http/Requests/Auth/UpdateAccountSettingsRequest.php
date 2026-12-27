<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAccountSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('first_name')) {
            $merge['first_name'] = trim((string) $this->input('first_name'));
        }
        if ($this->has('middle_name')) {
            $merge['middle_name'] = $this->filled('middle_name') ? trim((string) $this->input('middle_name')) : null;
        }
        if ($this->has('last_name')) {
            $merge['last_name'] = trim((string) $this->input('last_name'));
        }
        if ($this->has('contact_number')) {
            $merge['contact_number'] = $this->filled('contact_number') ? trim((string) $this->input('contact_number')) : null;
        }
        if ($this->filled('institution') && ! $this->filled('college_name')) {
            $merge['college_name'] = trim((string) $this->input('institution'));
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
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

            // Researcher profile fields
            'affiliation_type' => ['nullable', 'in:internal,external'],
            'college_id' => ['nullable', 'integer', 'exists:colleges,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'college_name' => ['nullable', 'string', 'max:255'],
            'department_name' => ['nullable', 'string', 'max:255'],
            'program_name' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:32'],

            // Reviewer profile fields (show_researcher_identity is strictly governed by Super Admin, never self-editable)
            'expertise' => ['nullable', 'string', 'max:2000'],
            'affiliation' => ['nullable', 'string', 'max:255'],
            'is_available' => ['nullable', 'boolean'],

            // Committee member (Secretariat / Chair) profile fields
            'title' => ['nullable', 'string', 'max:100'],
            'position_label' => ['nullable', 'string', 'max:150'],

            // Notification email preferences
            'email_preferences' => ['nullable', 'array'],
            'email_preferences.enabled' => ['nullable', 'boolean'],
            'email_preferences.workflow_updates' => ['nullable', 'boolean'],
            'email_preferences.appointments' => ['nullable', 'boolean'],
            'email_preferences.meetings' => ['nullable', 'boolean'],
        ];
    }
}
