<?php

namespace App\Http\Requests\Chair;

use Illuminate\Foundation\Http\FormRequest;

class StoreRecommendationLetterRequest extends FormRequest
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
            'title' => ['nullable', 'string', 'max:500'],
            'review_type' => ['nullable', 'string', 'max:100'],
            'num_sets' => ['nullable', 'string', 'max:50'],
            'envelope_type' => ['nullable', 'string', 'max:100'],
            'extra_notes' => ['nullable', 'string', 'max:10000'],
            'ethics_review_1' => ['nullable', 'array'],
            'ethics_review_1.*' => ['string', 'in:1,2,3,4,5,6'],
            'ethics_review_2' => ['nullable', 'array'],
            'ethics_review_2.*' => ['string', 'in:1,2,3,4,5,6,7,8,9,10,11,12,13'],
            'recommended_actions' => ['nullable', 'array'],
            'recommended_actions.*' => ['string', 'in:1,2'],
            'deadline' => ['nullable', 'date', 'after_or_equal:today'],
            'move_to_waiting_for_revision' => ['nullable', 'boolean'],
        ];
    }
}
