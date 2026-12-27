<?php

namespace App\Http\Requests\Chair;

use App\Enums\ReviewType;
use App\Models\Protocol;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueCertificateRequest extends FormRequest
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
        $protocol = $this->route('protocol');
        $protocolId = $protocol instanceof Protocol ? $protocol->id : $protocol;

        return [
            'reoc_code' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('protocols', 'reoc_code')->ignore($protocolId),
            ],
            'review_type' => [
                'nullable',
                'string',
                Rule::in([
                    ReviewType::Exempt->value,
                    ReviewType::Expedited->value,
                    ReviewType::FullBoard->value,
                ]),
            ],
            'study_title' => ['nullable', 'string', 'max:500'],
            'researcher_names' => ['nullable', 'string', 'max:500'],
            'protocol_version' => ['nullable', 'string', 'max:100'],
            'approved_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:approved_at'],
            'pickup_date' => ['nullable', 'date', 'after_or_equal:today'],
            'summary' => ['nullable', 'string', 'max:4000'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_title' => ['nullable', 'string', 'max:255'],
        ];
    }
}
