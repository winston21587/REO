<?php

namespace App\Enums;

enum ReviewType: string
{
    case Unassigned = 'unassigned';
    case Exempt = 'exempt';
    case Expedited = 'expedited';
    case FullBoard = 'full_board';

    public function label(): string
    {
        return match ($this) {
            self::Unassigned => 'Unassigned',
            self::Exempt => 'Exempt Review',
            self::Expedited => 'Expedited Review',
            self::FullBoard => 'Full Board Review',
        };
    }

    public function shortCode(): string
    {
        return match ($this) {
            self::Unassigned => 'UN',
            self::Exempt => 'EX',
            self::Expedited => 'ER',
            self::FullBoard => 'FR',
        };
    }

    public function certificateTitle(): string
    {
        return match ($this) {
            self::Exempt => 'Certificate of Exemption from Ethics Review',
            self::Expedited => 'Certificate of Ethical Clearance (Expedited Review)',
            self::FullBoard => 'Certificate of Ethical Clearance (Full Board Review)',
            self::Unassigned => 'Certificate of Ethical Clearance',
        };
    }

    public function requiresReviewers(): bool
    {
        return in_array($this, [self::Expedited, self::FullBoard], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
