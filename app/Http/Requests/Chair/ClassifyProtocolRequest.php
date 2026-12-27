<?php

namespace App\Http\Requests\Chair;

use App\Enums\ReviewType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ClassifyProtocolRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isChair() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'review_type' => [
                'required',
                'string',
                Rule::in([
                    ReviewType::Exempt->value,
                    ReviewType::Expedited->value,
                    ReviewType::FullBoard->value,
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
