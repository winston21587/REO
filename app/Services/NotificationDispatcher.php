<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Jobs\SendWorkflowNotificationEmail;
use App\Models\Protocol;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Facades\DB;

class NotificationDispatcher
{
    public function notifyUser(
        User $user,
        string $title,
        string $message,
        string $type = 'info',
        ?Protocol $protocol = null,
        ?string $actionUrl = null,
        bool $sendEmail = true,
        string $emailCategory = 'workflow_updates',
        string $actionLabel = 'View in Portal',
    ): UserNotification {
        $notification = UserNotification::create([
            'user_id' => $user->id,
            'protocol_id' => $protocol?->id,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'action_url' => $actionUrl,
            'is_read' => false,
        ]);

        if ($sendEmail && $user->wantsEmailFor($emailCategory)) {
            $subjectPrefix = $protocol ? "[{$protocol->display_code}] " : '[WMSU REO] ';
            $subjectLine = $subjectPrefix . $title;

            DB::afterCommit(static function () use (
                $user,
                $subjectLine,
                $title,
                $message,
                $protocol,
                $actionUrl,
                $actionLabel,
                $emailCategory
            ): void {
                SendWorkflowNotificationEmail::dispatch(
                    userId: $user->id,
                    subjectLine: $subjectLine,
                    heading: $title,
                    bodyText: $message,
                    protocolId: $protocol?->id,
                    actionUrl: $actionUrl,
                    actionLabel: $actionLabel,
                    preferenceCategory: $emailCategory,
                );
            });
        }

        return $notification;
    }

    public function notifyRole(
        UserRole $role,
        string $title,
        string $message,
        string $type = 'info',
        ?Protocol $protocol = null,
        ?string $actionUrl = null,
        bool $sendEmail = true,
        string $emailCategory = 'workflow_updates',
    ): void {
        $recipients = User::query()
            ->where('role', $role->value)
            ->where('is_active', true)
            ->get();

        foreach ($recipients as $user) {
            $this->notifyUser(
                user: $user,
                title: $title,
                message: $message,
                type: $type,
                protocol: $protocol,
                actionUrl: $actionUrl,
                sendEmail: $sendEmail,
                emailCategory: $emailCategory,
            );
        }
    }

    public function notifyResearcher(
        Protocol $protocol,
        string $title,
        string $message,
        string $type = 'status_update',
        ?string $actionUrl = null,
        bool $sendEmail = true,
    ): ?UserNotification {
        $user = $protocol->researcher?->user;
        if (! $user) {
            return null;
        }

        return $this->notifyUser(
            user: $user,
            title: $title,
            message: $message,
            type: $type,
            protocol: $protocol,
            actionUrl: $actionUrl ?? "/researcher/protocols/{$protocol->id}",
            sendEmail: $sendEmail,
        );
    }

    public function notifyAssignedReviewers(
        Protocol $protocol,
        string $title,
        string $message,
        string $type = 'assignment',
        ?string $actionUrl = null,
        bool $sendEmail = true,
    ): void {
        $assignments = $protocol->reviewerAssignments()->with('reviewer')->get();

        foreach ($assignments as $assignment) {
            if ($assignment->reviewer && $assignment->reviewer->is_active) {
                $this->notifyUser(
                    user: $assignment->reviewer,
                    title: $title,
                    message: $message,
                    type: $type,
                    protocol: $protocol,
                    actionUrl: $actionUrl ?? "/reviewer/protocols/{$protocol->id}",
                    sendEmail: $sendEmail,
                );
            }
        }
    }
}
