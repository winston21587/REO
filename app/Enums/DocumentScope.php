<?php

namespace App\Enums;

enum DocumentScope: string
{
    case ResearcherSubmission = 'researcher_submission';
    case OfficialReceipt = 'official_receipt';
    case ReviewerEvaluation = 'reviewer_evaluation';
    case RecommendationLetter = 'recommendation_letter';
    case CoverLetter = 'cover_letter';
    case ClearanceCertificate = 'clearance_certificate';

    public function label(): string
    {
        return match ($this) {
            self::ResearcherSubmission => 'Researcher Submission',
            self::OfficialReceipt => 'Official Receipt',
            self::ReviewerEvaluation => 'Reviewer Evaluation Sheet',
            self::RecommendationLetter => 'Result of Review / Recommendation Letter',
            self::CoverLetter => 'Cover Letter of Approval',
            self::ClearanceCertificate => 'Ethics Clearance Certificate',
        };
    }

    public function isConfidentialFromResearcher(): bool
    {
        return $this === self::ReviewerEvaluation;
    }

    public function isOfficialCommitteeOutput(): bool
    {
        return in_array($this, [
            self::RecommendationLetter,
            self::CoverLetter,
            self::ClearanceCertificate,
        ], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
