<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class VerifyOtpRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $otp = $this->input('otp', $this->input('code', ''));
        $email = $this->input('email', $this->session()->get('otp_pending_email', ''));

        $this->merge([
            'email' => strtolower(trim((string) $email)),
            'otp' => preg_replace('/\s+/', '', (string) $otp),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $length = (int) config('reo.auth.otp_length', 6);

        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'otp' => ['required', "digits:{$length}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'otp.required' => 'Please enter the 6-digit verification code sent to your email.',
            'otp.digits' => 'The verification code must be exactly 6 numeric digits.',
        ];
    }
}
