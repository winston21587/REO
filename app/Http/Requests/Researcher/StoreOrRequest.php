<?php

namespace App\Http\Requests\Researcher;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_active && $this->user()->isResearcher();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('or_number')) {
            $this->merge([
                'or_number' => trim((string) $this->input('or_number')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxKb = (int) config('reo.uploads.max_file_size_kb', 25600);

        return [
            'or_number' => ['required', 'string', 'max:100'],
            'token' => ['nullable', 'string', 'uuid'],
            'or_file' => ['nullable', 'file', "max:{$maxKb}", 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }
}
