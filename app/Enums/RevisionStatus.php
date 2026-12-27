<?php

namespace App\Enums;

enum RevisionStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Screened = 'screened';
    case UnderReview = 'under_review';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Working Draft',
            self::Submitted => 'Submitted for Screening',
            self::Screened => 'Secretariat Screened',
            self::UnderReview => 'Under Reviewer Re-Evaluation',
            self::Closed => 'Closed',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
