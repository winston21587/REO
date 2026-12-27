<?php

namespace App\Enums;

enum ProtocolStatus: string
{
    case PendingIntake = 'pending_intake';
    case Incomplete = 'incomplete';
    case IncompleteResubmitted = 'incomplete_resubmitted';
    case AwaitingHardcopy = 'awaiting_hardcopy';
    case AwaitingClassification = 'awaiting_classification';
    case NeedsReviewer = 'needs_reviewer';
    case UnderReview = 'under_review';
    case ReadyForChairDecision = 'ready_for_chair_decision';
    case WaitingForRevision = 'waiting_for_revision';
    case RevisionSubmitted = 'revision_submitted';
    case ReviewingRevisions = 'reviewing_revisions';
    case Approved = 'approved';
    case Disapproved = 'disapproved';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::PendingIntake => 'Pending Intake',
            self::Incomplete => 'Incomplete',
            self::IncompleteResubmitted => 'Corrections Resubmitted',
            self::AwaitingHardcopy => 'Awaiting Hardcopy',
            self::AwaitingClassification => 'Awaiting Classification',
            self::NeedsReviewer => 'Needs Reviewer',
            self::UnderReview => 'Under Review',
            self::ReadyForChairDecision => 'Ready for Chair Decision',
            self::WaitingForRevision => 'Waiting for Revision',
            self::RevisionSubmitted => 'Revision Submitted',
            self::ReviewingRevisions => 'Reviewing Revisions',
            self::Approved => 'Approved',
            self::Disapproved => 'Disapproved',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /**
     * 4-stage researcher progress tracker mapping:
     * 1 = Intake, 2 = Review, 3 = Revisions, 4 = Clearance
     */
    public function stageNumber(): int
    {
        return match ($this) {
            self::PendingIntake,
            self::Incomplete,
            self::IncompleteResubmitted,
            self::AwaitingHardcopy,
            self::AwaitingClassification => 1,

            self::NeedsReviewer,
            self::UnderReview,
            self::ReadyForChairDecision => 2,

            self::WaitingForRevision,
            self::RevisionSubmitted,
            self::ReviewingRevisions => 3,

            self::Approved,
            self::Disapproved,
            self::Withdrawn => 4,
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Approved => 'success',
            self::Disapproved, self::Incomplete => 'danger',
            self::WaitingForRevision, self::AwaitingHardcopy, self::AwaitingClassification, self::NeedsReviewer => 'warning',
            self::PendingIntake, self::IncompleteResubmitted, self::UnderReview, self::RevisionSubmitted, self::ReviewingRevisions, self::ReadyForChairDecision => 'info',
            self::Withdrawn => 'neutral',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Approved, self::Disapproved, self::Withdrawn], true);
    }

    /**
     * Valid forward/remediation state machine transitions.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingIntake => [
                self::Incomplete,
                self::AwaitingHardcopy,
                self::Withdrawn,
            ],
            self::Incomplete => [
                self::IncompleteResubmitted,
                self::AwaitingHardcopy,
                self::Withdrawn,
            ],
            self::IncompleteResubmitted => [
                self::Incomplete,
                self::AwaitingHardcopy,
                self::Withdrawn,
            ],
            self::AwaitingHardcopy => [
                self::Incomplete,
                self::AwaitingClassification,
                self::Withdrawn,
            ],
            self::AwaitingClassification => [
                self::NeedsReviewer,
                self::ReadyForChairDecision, // Exempt track
                self::Withdrawn,
            ],
            self::NeedsReviewer => [
                self::UnderReview,
                self::ReadyForChairDecision, // Reclassified to Exempt
                self::Withdrawn,
            ],
            self::UnderReview => [
                self::ReadyForChairDecision,
                self::NeedsReviewer,
                self::Withdrawn,
            ],
            self::ReadyForChairDecision => [
                self::Approved,
                self::WaitingForRevision,
                self::Disapproved,
                self::UnderReview,
                self::ReviewingRevisions,
                self::Withdrawn,
            ],
            self::WaitingForRevision => [
                self::RevisionSubmitted,
                self::Withdrawn,
            ],
            self::RevisionSubmitted => [
                self::WaitingForRevision, // Secretariat returns incomplete revision
                self::ReviewingRevisions, // Dispatched to reviewers
                self::ReadyForChairDecision, // Minor revision fast-tracked to Chair
                self::Withdrawn,
            ],
            self::ReviewingRevisions => [
                self::ReadyForChairDecision,
                self::Withdrawn,
            ],
            self::Approved, self::Disapproved, self::Withdrawn => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
