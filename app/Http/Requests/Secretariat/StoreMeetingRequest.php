<?php

namespace App\Http\Requests\Secretariat;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isSecretariat() || $user->isChair());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(['Regular', 'Special'])],
            'meeting_date' => ['required', 'date'],
            'venue' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', Rule::in(['Scheduled', 'Completed', 'Cancelled'])],
            'agenda_status' => ['nullable', 'string', Rule::in(['Draft', 'Provisional', 'Final'])],
            'minutes' => ['nullable', 'string', 'max:20000'],
            'attendee_ids' => ['nullable', 'array'],
            'attendee_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('users', 'id')
                    ->whereIn('role', [UserRole::Chair->value, UserRole::Reviewer->value, UserRole::Admin->value])
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
            'invite_all_committee' => ['nullable', 'boolean'],
        ];
    }
}
