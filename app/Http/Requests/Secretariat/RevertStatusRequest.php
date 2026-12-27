<?php

namespace App\Http\Requests\Secretariat;

use App\Enums\ProtocolStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RevertStatusRequest extends FormRequest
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
            'target_status' => ['required', 'string', Rule::in(ProtocolStatus::values())],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ];
    }
}
