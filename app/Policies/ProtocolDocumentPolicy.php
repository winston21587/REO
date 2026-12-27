<?php

namespace App\Policies;

use App\Enums\DocumentScope;
use App\Enums\RevisionStatus;
use App\Enums\UserRole;
use App\Models\ProtocolDocument;
use App\Models\User;

class ProtocolDocumentPolicy
{
    public function view(User $user, ProtocolDocument $document): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isSuperAdmin() || $user->isSecretariat() || $user->isChair()) {
            return true;
        }

        $protocol = $document->protocol;
        if (! $protocol) {
            return false;
        }

        // Researcher access: strictly own protocol, NEVER confidential reviewer sheets
        // and NEVER physical-claim-only certification documents (Clearance Certificate / Cover Letter).
        // Recommendation Letters remain viewable & downloadable by the researcher.
        if ($user->role === UserRole::Researcher) {
            if ($user->researcher?->id !== $protocol->researcher_id) {
                return false;
            }

            if (in_array($document->role_scope, [
                DocumentScope::ReviewerEvaluation,
                DocumentScope::ClearanceCertificate,
                DocumentScope::CoverLetter,
            ], true)) {
                return false;
            }

            if (! $document->is_visible_to_researcher) {
                return false;
            }

            return true;
        }

        // Reviewer access: must be assigned, enforces SOP 4.3 anonymity & requirement visibility flags
        if ($user->isReviewer()) {
            $isAssigned = $protocol->reviewerAssignments()
                ->where('reviewer_id', $user->id)
                ->exists();

            if (! $isAssigned) {
                return false;
            }

            // Reviewers may view their own confidential evaluation uploads, never other reviewers' sheets
            if ($document->role_scope === DocumentScope::ReviewerEvaluation) {
                return $document->uploaded_by === $user->id;
            }

            // Official Receipts are strictly Secretariat/Researcher financial records
            if ($document->role_scope === DocumentScope::OfficialReceipt) {
                return false;
            }

            // Enforce DocumentRequirement::is_viewable_for_reviewer server-side
            $requirement = $document->requirement;
            if ($requirement && ! $requirement->is_viewable_for_reviewer) {
                return false;
            }

            // Blind evaluation defense-in-depth for CVs even if requirement FK is null
            if (
                $requirement === null
                && $user->reviewer?->show_researcher_identity !== true
                && preg_match('/\b(curriculum vitae|cv|official receipt|\bor\b)\b/i', $document->slot_label_snapshot)
            ) {
                return false;
            }

            return true;
        }

        return false;
    }

    public function download(User $user, ProtocolDocument $document): bool
    {
        // Certification documents are strictly claimed in person at the REO office (never downloadable by researchers)
        if ($user->role === UserRole::Researcher && in_array($document->role_scope, [
            DocumentScope::ClearanceCertificate,
            DocumentScope::CoverLetter,
        ], true)) {
            return false;
        }

        if (! $this->view($user, $document)) {
            return false;
        }

        if ($user->isReviewer() && $document->role_scope !== DocumentScope::ReviewerEvaluation) {
            $requirement = $document->requirement;
            if ($requirement && ! $requirement->is_downloadable_for_reviewer) {
                return false;
            }
        }

        return true;
    }

    public function delete(User $user, ProtocolDocument $document): bool
    {
        if (! $user->is_active) {
            return false;
        }

        // Never delete a document that has reviewer remarks (preserve FK audit integrity)
        if ($document->reviewerRemarks()->exists()) {
            return false;
        }

        if ($user->isResearcher()) {
            return $user->researcher?->id === $document->protocol?->researcher_id
                && $document->revision?->status === RevisionStatus::Draft
                && $document->uploaded_by === $user->id;
        }

        if ($user->isReviewer() && $document->role_scope === DocumentScope::ReviewerEvaluation) {
            if ($document->uploaded_by !== $user->id) {
                return false;
            }

            return $document->protocol?->reviewerAssignments()
                ->where('reviewer_id', $user->id)
                ->where('status', '!=', 'completed')
                ->exists() ?? false;
        }

        return false;
    }
}
