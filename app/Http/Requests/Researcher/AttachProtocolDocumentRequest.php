<?php

namespace App\Http\Requests\Researcher;

use Illuminate\Foundation\Http\FormRequest;

class AttachProtocolDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_active && $this->user()->isResearcher();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'uuid'],
            'document_requirement_id' => ['nullable', 'integer', 'exists:document_requirements,id'],
            'supersedes_document_id' => ['nullable', 'integer', 'exists:protocol_documents,id'],
        ];
    }
}
