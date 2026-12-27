<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCmsContentRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const ALLOWED_SECTIONS = [
        'branding',
        'auth',
        'homepage',
        'instructions',
        'resources',
        'legal',
        'footer',
    ];

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->is_active && $user->isSuperAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'section' => ['nullable', 'string', Rule::in(self::ALLOWED_SECTIONS)],
            'entries' => ['nullable', 'array'],
            'entries.*' => ['nullable', 'string', 'max:20000'],
            'images' => ['nullable', 'array'],
            'images.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }
}
