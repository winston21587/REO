<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->isResearcher();
    }

    public function view(User $user, Meeting $meeting): bool
    {
        if (! $user->is_active || $user->isResearcher()) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isSecretariat() || $user->isChair()) {
            return true;
        }

        if ($user->isReviewer()) {
            return $meeting->attendees()->where('user_id', $user->id)->exists()
                || $meeting->agenda_status === 'Final';
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->is_active && ($user->isSecretariat() || $user->isChair());
    }

    public function update(User $user, Meeting $meeting): bool
    {
        return $user->is_active && ($user->isSecretariat() || $user->isChair());
    }

    public function delete(User $user, Meeting $meeting): bool
    {
        return $user->is_active && ($user->isSecretariat() || $user->isChair());
    }

    public function manageAgenda(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting);
    }

    public function manageAttendees(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting);
    }

    public function rsvp(User $user, Meeting $meeting): bool
    {
        if (! $user->is_active || $user->isResearcher()) {
            return false;
        }

        return $meeting->attendees()->where('user_id', $user->id)->exists();
    }
}
