<?php

namespace App\Policies;

use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Models\Protocol;
use App\Models\User;
use App\Services\ProtocolWorkflowService;

class ProtocolPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isSecretariat() || $user->isChair()) {
            return true;
        }

        if ($user->isResearcher()) {
            return $user->researcher !== null && $protocol->researcher_id === $user->researcher->id;
        }

        if ($user->isReviewer()) {
            return $protocol->reviewerAssignments()
                ->where('reviewer_id', $user->id)
                ->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->isResearcher() && $user->researcher !== null;
    }

    public function uploadDocument(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isResearcher() && $user->researcher?->id === $protocol->researcher_id) {
            return in_array($protocol->status, [
                ProtocolStatus::Incomplete,
                ProtocolStatus::WaitingForRevision,
                ProtocolStatus::PendingIntake,
            ], true) || $protocol->or_status === OrStatus::Rejected;
        }

        if ($user->isReviewer()) {
            return $this->evaluate($user, $protocol);
        }

        return false;
    }

    public function submitRevision(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active || ! $user->isResearcher()) {
            return false;
        }

        if ($user->researcher?->id !== $protocol->researcher_id) {
            return false;
        }

        return in_array($protocol->status, [
            ProtocolStatus::Incomplete,
            ProtocolStatus::WaitingForRevision,
        ], true);
    }

    public function correctCv(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active || ! $user->isResearcher()) {
            return false;
        }

        return $user->researcher?->id === $protocol->researcher_id
            && $protocol->cv_status === 'invalid'
            && ! $protocol->status->isTerminal();
    }

    public function uploadOr(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active || ! $user->isResearcher()) {
            return false;
        }

        return $user->researcher?->id === $protocol->researcher_id
            && $protocol->or_status !== OrStatus::Verified
            && ! $protocol->status->isTerminal();
    }

    public function triageIntake(User $user, Protocol $protocol): bool
    {
        return $user->is_active && $user->isSecretariat() && ! $protocol->status->isTerminal();
    }

    public function verifyOr(User $user, Protocol $protocol): bool
    {
        return $user->is_active && $user->isSecretariat() && ! $protocol->status->isTerminal();
    }

    public function verifyCv(User $user, Protocol $protocol): bool
    {
        return $user->is_active && $user->isSecretariat() && ! $protocol->status->isTerminal();
    }

    public function logHardcopy(User $user, Protocol $protocol): bool
    {
        return $user->is_active
            && $user->isSecretariat()
            && $protocol->status === ProtocolStatus::AwaitingHardcopy;
    }

    public function assignReviewers(User $user, Protocol $protocol): bool
    {
        return $user->is_active
            && ($user->isSecretariat() || $user->isChair())
            && in_array($protocol->status, [
                ProtocolStatus::NeedsReviewer,
                ProtocolStatus::UnderReview,
                ProtocolStatus::ReviewingRevisions,
            ], true);
    }

    public function screenRevision(User $user, Protocol $protocol): bool
    {
        return $user->is_active
            && $user->isSecretariat()
            && $protocol->status === ProtocolStatus::RevisionSubmitted;
    }

    public function evaluate(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active || ! $user->isReviewer()) {
            return false;
        }

        if (! in_array($protocol->status, [ProtocolStatus::UnderReview, ProtocolStatus::ReviewingRevisions], true)) {
            return false;
        }

        return $protocol->reviewerAssignments()
            ->where('reviewer_id', $user->id)
            ->where('status', '!=', 'completed')
            ->exists();
    }

    public function classify(User $user, Protocol $protocol): bool
    {
        return $user->is_active
            && $user->isChair()
            && $protocol->status === ProtocolStatus::AwaitingClassification;
    }

    public function issueVerdict(User $user, Protocol $protocol): bool
    {
        return $user->is_active
            && $user->isChair()
            && $protocol->status === ProtocolStatus::ReadyForChairDecision;
    }

    public function generateRecommendationLetter(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active || ! $user->isChair()) {
            return false;
        }

        return $this->canIssueRecommendationLetterInCurrentState($protocol);
    }

    public function sendRecommendationLetter(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active || ! ($user->isSecretariat() || $user->isChair())) {
            return false;
        }

        return $this->canIssueRecommendationLetterInCurrentState($protocol);
    }

    /**
     * Recommendation Letters may ONLY be generated AFTER reviewers finish evaluating
     * (ReadyForChairDecision, or WaitingForRevision if no letter has been generated yet for this round),
     * and at most ONCE per revision round.
     */
    private function canIssueRecommendationLetterInCurrentState(Protocol $protocol): bool
    {
        if (! in_array($protocol->status, [
            ProtocolStatus::ReadyForChairDecision,
            ProtocolStatus::WaitingForRevision,
        ], true)) {
            return false;
        }

        return ! app(ProtocolWorkflowService::class)->hasRecommendationLetterForCurrentRound($protocol);
    }

    public function issueCertificate(User $user, Protocol $protocol): bool
    {
        return $user->is_active
            && $user->isChair()
            && in_array($protocol->status, [
                ProtocolStatus::ReadyForChairDecision,
                ProtocolStatus::Approved,
            ], true);
    }

    public function revertStatus(User $user, Protocol $protocol): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return $user->isSecretariat() || $user->isChair();
    }

    public function viewResearcherIdentity(User $user, Protocol $protocol): bool
    {
        if ($user->isSuperAdmin() || $user->isSecretariat() || $user->isChair()) {
            return true;
        }

        if ($user->isResearcher()) {
            return $user->researcher?->id === $protocol->researcher_id;
        }

        if ($user->isReviewer()) {
            return ($user->reviewer?->show_researcher_identity === true)
                && $protocol->reviewerAssignments()->where('reviewer_id', $user->id)->exists();
        }

        return false;
    }

    /**
     * SOP 4.3: Reviewers are ALWAYS anonymized to researchers and peer reviewers.
     */
    public function viewReviewerIdentity(User $user, Protocol $protocol): bool
    {
        return $user->is_active && ($user->isSuperAdmin() || $user->isSecretariat() || $user->isChair());
    }
}
