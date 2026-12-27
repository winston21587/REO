<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'password',
        'role',
        'is_active',
        'require_password_change',
        'email_verified_at',
        'otp_code_hash',
        'otp_expires_at',
        'email_preferences',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'otp_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'require_password_change' => 'boolean',
            'email_verified_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'email_preferences' => 'array',
            'password' => 'hashed',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ])));
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        $current = $this->role instanceof UserRole ? $this->role->value : (string) $this->role;

        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : strtolower(trim($role));
            if ($current === $value) {
                return true;
            }
        }

        return false;
    }

    public function isResearcher(): bool
    {
        return $this->hasRole(UserRole::Researcher);
    }

    public function isReviewer(): bool
    {
        return $this->hasRole(UserRole::Reviewer);
    }

    public function isSecretariat(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    public function isChair(): bool
    {
        return $this->hasRole(UserRole::Chair);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(UserRole::SuperAdmin);
    }

    public function wantsEmailFor(string $category = 'workflow_updates'): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $prefs = $this->email_preferences ?? [];
        if (array_key_exists('enabled', $prefs) && $prefs['enabled'] === false) {
            return false;
        }

        return (bool) ($prefs[$category] ?? true);
    }

    public function researcher(): HasOne
    {
        return $this->hasOne(Researcher::class);
    }

    public function reviewer(): HasOne
    {
        return $this->hasOne(Reviewer::class);
    }

    public function committeeMember(): HasOne
    {
        return $this->hasOne(CommitteeMember::class);
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function reviewerAssignments(): HasMany
    {
        return $this->hasMany(ProtocolReviewerAssignment::class, 'reviewer_id');
    }

    public function meetingAttendances(): HasMany
    {
        return $this->hasMany(MeetingAttendee::class);
    }
}
