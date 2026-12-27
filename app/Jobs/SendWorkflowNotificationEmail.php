<?php

namespace App\Jobs;

use App\Mail\WorkflowStatusMail;
use App\Models\Protocol;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendWorkflowNotificationEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly int $userId,
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly string $bodyText,
        public readonly ?int $protocolId = null,
        public readonly ?string $actionUrl = null,
        public readonly string $actionLabel = 'Open Portal',
        public readonly string $preferenceCategory = 'workflow_updates',
    ) {}

    public function handle(): void
    {
        $user = User::find($this->userId);
        if (! $user || ! $user->wantsEmailFor($this->preferenceCategory)) {
            return;
        }

        $protocol = $this->protocolId ? Protocol::find($this->protocolId) : null;

        Mail::to($user->email)->send(new WorkflowStatusMail(
            recipient: $user,
            subjectLine: $this->subjectLine,
            heading: $this->heading,
            bodyText: $this->bodyText,
            protocol: $protocol,
            actionUrl: $this->actionUrl,
            actionLabel: $this->actionLabel,
        ));
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('Workflow notification email permanently failed', [
            'user_id' => $this->userId,
            'protocol_id' => $this->protocolId,
            'subject' => $this->subjectLine,
            'error' => $exception->getMessage(),
        ]);
    }
}
