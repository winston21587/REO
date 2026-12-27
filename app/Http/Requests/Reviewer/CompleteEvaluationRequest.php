<?php

namespace App\Http\Requests\Reviewer;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isReviewer() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => [
                'required',
                'string',
                Rule::in([
                    'approved',
                    'minor_modifications',
                    'major_modifications',
                    'disapproved',
                    'approve',
                    'minor_revision',
                    'major_revision',
                    'disapprove',
                    'exempt',
                ]),
            ],
            'summary_remarks' => ['required', 'string', 'min:5', 'max:20000'],
        ];
    }

    public function normalizedDecision(): string
    {
        return match ((string) $this->input('decision')) {
            'approve', 'exempt', 'approved' => 'approved',
            'minor_revision', 'minor_modifications' => 'minor_modifications',
            'major_revision', 'major_modifications' => 'major_modifications',
            'disapprove', 'disapproved' => 'disapproved',
            default => (string) $this->input('decision'),
        };
    }

    public function formattedSummaryRemarks(): string
    {
        $remarks = trim((string) $this->input('summary_remarks'));
        if ((string) $this->input('decision') === 'exempt' && stripos($remarks, '[Recommended Exempt]') === false) {
            return "[Recommended Exempt]\n" . $remarks;
        }

        return $remarks;
    }
}
