<?php

namespace App\Http\Requests\Reviewer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RsvpMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isReviewer() || $user->isChair() || $user->isSecretariat());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['Confirmed', 'Regrets'])],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
