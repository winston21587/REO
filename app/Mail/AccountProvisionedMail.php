<?php

namespace App\Mail;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountProvisionedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $temporaryPassword,
    ) {}

    public function envelope(): Envelope
    {
        $roleLabel = $this->user->role instanceof UserRole
            ? $this->user->role->label()
            : ucfirst((string) $this->user->role);

        return new Envelope(
            subject: "Welcome to WMSU REO Portal — {$roleLabel} Account Provisioned",
        );
    }

    public function content(): Content
    {
        $roleLabel = $this->user->role instanceof UserRole
            ? $this->user->role->label()
            : ucfirst((string) $this->user->role);

        return new Content(
            view: 'emails.account_provisioned',
            with: [
                'user' => $this->user,
                'roleLabel' => $roleLabel,
                'temporaryPassword' => $this->temporaryPassword,
                'loginUrl' => rtrim((string) config('app.url'), '/') . '/login',
            ],
        );
    }
}
