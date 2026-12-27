<?php

namespace App\Http\Requests\Secretariat;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignReviewersRequest extends FormRequest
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
            'reviewer_ids' => ['required', 'array', 'min:1', 'max:10'],
            'reviewer_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::Reviewer->value)
                    ->where('is_active', true)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reviewer_ids.required' => 'Please select at least one Ethics Reviewer to assign.',
            'reviewer_ids.*.exists' => 'One or more selected users are not active Ethics Reviewers.',
        ];
    }
}
