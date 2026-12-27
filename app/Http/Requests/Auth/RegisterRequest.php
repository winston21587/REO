<?php

namespace App\Http\Requests\Auth;

use App\Models\College;
use App\Models\Department;
use App\Models\Program;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $affiliation = strtolower(trim((string) $this->input('affiliation_type', 'internal')));
        if (! in_array($affiliation, ['internal', 'external'], true)) {
            $affiliation = 'internal';
        }

        $collegeName = $this->input('college_name');
        if (blank($collegeName) && $this->filled('institution')) {
            $collegeName = $this->input('institution');
        }

        $this->merge([
            'first_name' => trim((string) $this->input('first_name', '')),
            'middle_name' => $this->filled('middle_name') ? trim((string) $this->input('middle_name')) : null,
            'last_name' => trim((string) $this->input('last_name', '')),
            'email' => strtolower(trim((string) $this->input('email', ''))),
            'affiliation_type' => $affiliation,
            'college_name' => is_string($collegeName) ? trim($collegeName) : null,
            'department_name' => $this->filled('department_name') ? trim((string) $this->input('department_name')) : null,
            'program_name' => $this->filled('program_name') ? trim((string) $this->input('program_name')) : null,
            'contact_number' => $this->filled('contact_number') ? trim((string) $this->input('contact_number')) : null,
        ]);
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
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
            'affiliation_type' => ['required', 'in:internal,external'],
            'college_id' => ['nullable', 'integer', 'exists:colleges,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'college_name' => ['nullable', 'string', 'max:255'],
            'department_name' => ['nullable', 'string', 'max:255'],
            'program_name' => ['nullable', 'string', 'max:255'],
            'institution' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:32'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $type = $this->input('affiliation_type');

            if ($type === 'internal') {
                if (! $this->filled('college_id') && ! $this->filled('college_name')) {
                    $v->errors()->add('college_id', 'Please select your WMSU College.');
                }

                if ($this->filled('college_id') && $this->filled('department_id')) {
                    $deptMatches = Department::whereKey((int) $this->input('department_id'))
                        ->where('college_id', (int) $this->input('college_id'))
                        ->exists();

                    if (! $deptMatches) {
                        $v->errors()->add('department_id', 'Selected department does not belong to the chosen college.');
                    }
                }

                if ($this->filled('department_id') && $this->filled('program_id')) {
                    $progMatches = Program::whereKey((int) $this->input('program_id'))
                        ->where('department_id', (int) $this->input('department_id'))
                        ->exists();

                    if (! $progMatches) {
                        $v->errors()->add('program_id', 'Selected program does not belong to the chosen department.');
                    }
                }
            } else {
                if (! $this->filled('college_name') && ! $this->filled('institution')) {
                    $v->errors()->add('institution', 'Please provide your affiliated institution or organization.');
                }
            }

            if ($this->filled('college_id')) {
                $collegeActive = College::whereKey((int) $this->input('college_id'))
                    ->where('is_active', true)
                    ->exists();
                if (! $collegeActive) {
                    $v->errors()->add('college_id', 'Selected college is no longer active.');
                }
            }
        });
    }
}
