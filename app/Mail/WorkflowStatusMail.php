<?php

namespace App\Mail;

use App\Models\Protocol;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkflowStatusMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $recipient,
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly string $bodyText,
        public readonly ?Protocol $protocol = null,
        public readonly ?string $actionUrl = null,
        public readonly string $actionLabel = 'Open Portal',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $resolvedActionUrl = $this->actionUrl
            ? (str_starts_with($this->actionUrl, 'http') ? $this->actionUrl : $baseUrl . '/' . ltrim($this->actionUrl, '/'))
            : $baseUrl;

        return new Content(
            view: 'emails.workflow_status',
            with: [
                'recipient' => $this->recipient,
                'heading' => $this->heading,
                'bodyText' => $this->bodyText,
                'protocol' => $this->protocol,
                'actionUrl' => $resolvedActionUrl,
                'actionLabel' => $this->actionLabel,
            ],
        );
    }
}
