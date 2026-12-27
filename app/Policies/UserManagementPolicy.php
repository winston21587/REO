<?php

namespace App\Policies;

use App\Models\User;

class UserManagementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->isSuperAdmin() || $user->isSecretariat());
    }

    public function provisionStaff(User $user): bool
    {
        return $user->is_active && $user->isSuperAdmin();
    }

    /**
     * Secretariat (admin) is strictly restricted to managing researcher accounts only.
     * Secretariat can NEVER modify, deactivate, or delete chair, admin, super_admin, or reviewer accounts.
     */
    public function manage(User $user, User $target): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // Prevent self-lockout / self-deletion
        if ($user->id === $target->id) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isSecretariat()) {
            return $target->isResearcher();
        }

        return false;
    }

    public function updateProfile(User $user, User $target): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->id === $target->id || $this->manage($user, $target);
    }

    public function toggleStatus(User $user, User $target): bool
    {
        return $this->manage($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        return $this->manage($user, $target);
    }
}
