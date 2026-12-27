<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OtpVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $otpCode,
        public readonly string $purpose = 'verify_email',
        public readonly int $ttlMinutes = 10,
    ) {}

    public function envelope(): Envelope
    {
        $subject = match ($this->purpose) {
            'reset_password' => 'WMSU REO Portal — Password Reset Verification Code',
            default => 'WMSU REO Portal — Email Verification Code',
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.otp_verification',
            with: [
                'user' => $this->user,
                'otpCode' => $this->otpCode,
                'purpose' => $this->purpose,
                'ttlMinutes' => $this->ttlMinutes,
                'portalUrl' => rtrim((string) config('app.url'), '/'),
            ],
        );
    }
}
