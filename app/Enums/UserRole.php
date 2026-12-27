<?php

namespace App\Enums;

enum UserRole: string
{
    case Researcher = 'researcher';
    case Reviewer = 'reviewer';
    case Admin = 'admin';
    case Chair = 'chair';
    case SuperAdmin = 'super_admin';

    public function label(): string
    {
        return match ($this) {
            self::Researcher => 'Researcher',
            self::Reviewer => 'Ethics Reviewer',
            self::Admin => 'REO Secretariat',
            self::Chair => 'REO Chair',
            self::SuperAdmin => 'Super Administrator',
        };
    }

    public function dashboardRoute(): string
    {
        return match ($this) {
            self::Researcher => 'researcher.dashboard',
            self::Reviewer => 'reviewer.dashboard',
            self::Admin => 'secretariat.intake.index',
            self::Chair => 'chair.desk.index',
            self::SuperAdmin => 'super_admin.accounts.index',
        };
    }

    public function isStaff(): bool
    {
        return in_array($this, [self::Admin, self::Chair, self::SuperAdmin], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
