<?php

namespace App\Http\Requests\Chair;

use Illuminate\Foundation\Http\FormRequest;

class SaveSynthesisRequest extends FormRequest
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
            'chair_synthesis_notes' => ['nullable', 'string', 'max:20000'],
            'synthesis_notes' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function resolvedNotes(): string
    {
        $primary = $this->input('chair_synthesis_notes');
        $fallback = $this->input('synthesis_notes');

        return trim((string) ($primary !== null ? $primary : ($fallback ?? '')));
    }
}
