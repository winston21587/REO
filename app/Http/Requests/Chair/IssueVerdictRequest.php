<?php

namespace App\Http\Requests\Chair;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IssueVerdictRequest extends FormRequest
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
            'decision' => ['required', 'string', Rule::in(['approved', 'modifications_required', 'disapproved'])],
            'synthesis_notes' => ['nullable', 'string', 'max:20000'],
            'remarks' => ['nullable', 'string', 'max:20000'],
            'revision_deadline' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $decision = (string) $this->input('decision', '');
            if (in_array($decision, ['modifications_required', 'disapproved'], true) && $this->resolvedSynthesisNotes() === '') {
                $validator->errors()->add(
                    'remarks',
                    'Written synthesis notes or remarks are required when issuing Modifications Required or Disapproved verdicts.'
                );
            }
        });
    }

    public function resolvedSynthesisNotes(): string
    {
        $synthesis = trim((string) $this->input('synthesis_notes', ''));
        $remarks = trim((string) $this->input('remarks', ''));

        if ($synthesis !== '' && $remarks !== '' && $synthesis !== $remarks) {
            return $synthesis . "\n\n" . $remarks;
        }

        return $remarks !== '' ? $remarks : $synthesis;
    }
}
