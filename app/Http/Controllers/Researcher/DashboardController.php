<?php

namespace App\Http\Controllers\Researcher;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Http\Controllers\Controller;
use App\Models\Protocol;
use App\Services\SubmissionRateLimitService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $researcher = $user->researcher;

        abort_if($researcher === null, 403, 'Researcher profile is not configured for this account.');

        $search = trim((string) $request->query('q', ''));
        $statusFilter = trim((string) $request->query('status', 'all'));

        $terminalValues = [
            ProtocolStatus::Approved->value,
            ProtocolStatus::Disapproved->value,
            ProtocolStatus::Withdrawn->value,
        ];

        $actionRequiredStatuses = [
            ProtocolStatus::Incomplete->value,
            ProtocolStatus::WaitingForRevision->value,
            ProtocolStatus::AwaitingHardcopy->value,
        ];

        // Compute KPIs with lightweight aggregate queries (zero N+1)
        $baseQuery = Protocol::query()->where('researcher_id', $researcher->id);

        $totalCount = (clone $baseQuery)->count();
        $approvedCount = (clone $baseQuery)->where('status', ProtocolStatus::Approved->value)->count();
        $activeCount = (clone $baseQuery)->whereNotIn('status', $terminalValues)->count();
        $actionRequiredCount = (clone $baseQuery)
            ->whereNotIn('status', $terminalValues)
            ->where(function ($q) use ($actionRequiredStatuses): void {
                $q->whereIn('status', $actionRequiredStatuses)
                    ->orWhere('or_status', OrStatus::Rejected->value)
                    ->orWhere('cv_status', 'invalid');
            })
            ->count();

        $kpis = [
            'total' => $totalCount,
            'active' => $activeCount,
            'actionRequired' => $actionRequiredCount,
            'approved' => $approvedCount,
        ];

        // Build filtered protocols ledger query
        $protocolsQuery = Protocol::query()
            ->where('researcher_id', $researcher->id)
            ->with([
                'latestRevision',
                'feedbacks' => fn ($q) => $q->where('is_visible_to_researcher', true)->latest()->limit(1),
                'appointments' => fn ($q) => $q->where('status', 'scheduled')->orderBy('appointment_date')->limit(1),
            ])
            ->withCount([
                'currentDocuments as active_documents_count' => fn ($q) => $q
                    ->where('is_visible_to_researcher', true)
                    ->whereNotIn('role_scope', [
                        DocumentScope::ReviewerEvaluation->value,
                        DocumentScope::ClearanceCertificate->value,
                        DocumentScope::CoverLetter->value,
                    ]),
                'currentDocuments as clearance_documents_count' => fn ($q) => $q
                    ->whereIn('role_scope', [
                        DocumentScope::ClearanceCertificate->value,
                        DocumentScope::CoverLetter->value,
                    ]),
                'reviewerAssignments as reviewer_count',
            ]);

        if ($search !== '') {
            $protocolsQuery->where(function ($q) use ($search): void {
                $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
                $q->where('study_title', 'like', $like)
                    ->orWhere('protocol_code', 'like', $like)
                    ->orWhere('reoc_code', 'like', $like)
                    ->orWhere('category_name_snapshot', 'like', $like);
            });
        }

        if ($statusFilter === 'action_required') {
            $protocolsQuery->whereNotIn('status', $terminalValues)
                ->where(function ($q) use ($actionRequiredStatuses): void {
                    $q->whereIn('status', $actionRequiredStatuses)
                        ->orWhere('or_status', OrStatus::Rejected->value)
                        ->orWhere('cv_status', 'invalid');
                });
        } elseif ($statusFilter === 'active') {
            $protocolsQuery->whereNotIn('status', $terminalValues);
        } elseif ($statusFilter === 'approved') {
            $protocolsQuery->where('status', ProtocolStatus::Approved->value);
        } elseif ($statusFilter !== '' && $statusFilter !== 'all') {
            $validStatus = ProtocolStatus::tryFrom($statusFilter);
            if ($validStatus !== null) {
                $protocolsQuery->where('status', $validStatus->value);
            }
        }

        $protocols = $protocolsQuery
            ->latest('updated_at')
            ->paginate(12)
            ->withQueryString();

        // Attach computed convenience properties (latestFeedback, upcomingAppointment, nextAction)
        $nextActions = [];
        foreach ($protocols as $protocol) {
            $latestFeedback = $protocol->feedbacks->first();
            $upcomingAppointment = $protocol->appointments->first();
            $protocol->setRelation('latestFeedback', $latestFeedback);
            $protocol->setRelation('upcomingAppointment', $upcomingAppointment);

            $nextActions[$protocol->id] = $this->resolveNextAction($protocol);
        }

        $statusOptions = [
            'all' => 'All Protocols',
            'action_required' => 'Action Required',
            'active' => 'In Progress',
            'approved' => 'Approved / Cleared',
            ProtocolStatus::PendingIntake->value => ProtocolStatus::PendingIntake->label(),
            ProtocolStatus::Incomplete->value => ProtocolStatus::Incomplete->label(),
            ProtocolStatus::AwaitingHardcopy->value => ProtocolStatus::AwaitingHardcopy->label(),
            ProtocolStatus::UnderReview->value => ProtocolStatus::UnderReview->label(),
            ProtocolStatus::WaitingForRevision->value => ProtocolStatus::WaitingForRevision->label(),
            ProtocolStatus::Disapproved->value => ProtocolStatus::Disapproved->label(),
        ];

        $quotaStatus = SubmissionRateLimitService::getSubmissionStatus($researcher);

        return view('researcher.dashboard', [
            'protocols' => $protocols,
            'kpis' => $kpis,
            'filters' => [
                'q' => $search,
                'status' => $statusFilter,
            ],
            'nextActions' => $nextActions,
            'statusOptions' => $statusOptions,
            'quotaStatus' => $quotaStatus,
        ]);
    }

    /**
     * Compute high-contrast "Next Action" callout metadata for each researcher protocol card/row.
     *
     * @return array{tone: string, requires_action: bool, label: string, summary: string, cta_label: string, cta_url: string}
     */
    private function resolveNextAction(Protocol $protocol): array
    {
        $workspaceUrl = route('researcher.protocols.show', $protocol);

        if ($protocol->or_status === OrStatus::Rejected && ! $protocol->status->isTerminal()) {
            return [
                'tone' => 'danger',
                'requires_action' => true,
                'label' => 'Official Receipt Rejected',
                'summary' => $protocol->or_rejection_remarks ?: 'Re-upload a valid Official Receipt and OR number in your workspace.',
                'cta_label' => 'Update Official Receipt',
                'cta_url' => $workspaceUrl . '#or-panel',
            ];
        }

        if ($protocol->cv_status === 'invalid' && ! $protocol->status->isTerminal()) {
            return [
                'tone' => 'warning',
                'requires_action' => true,
                'label' => 'Project Classification Correction Needed',
                'summary' => $protocol->cv_remarks ?: 'Your CV did not match the selected project category. Update classification in-place.',
                'cta_label' => 'Correct Classification',
                'cta_url' => $workspaceUrl . '#cv-panel',
            ];
        }

        return match ($protocol->status) {
            ProtocolStatus::Incomplete => [
                'tone' => 'danger',
                'requires_action' => true,
                'label' => 'Intake Deficiencies Flagged',
                'summary' => 'Review Secretariat intake notes, attach missing or corrected documents, and resubmit.',
                'cta_label' => 'Fix Intake Package',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::WaitingForRevision => [
                'tone' => 'warning',
                'requires_action' => true,
                'label' => 'Committee Revisions Requested',
                'summary' => 'Inspect anonymized reviewer remarks and the Recommendation Letter, then upload delta revisions.',
                'cta_label' => 'Open Revision Studio',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::AwaitingHardcopy => [
                'tone' => 'warning',
                'requires_action' => true,
                'label' => 'Submit Physical Hardcopy Dossier',
                'summary' => 'Digital intake passed. Deliver the required hardcopy package to the WMSU REO office.',
                'cta_label' => 'View Drop-off Details',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::Approved => [
                'tone' => 'success',
                'requires_action' => false,
                'label' => 'Ethics Clearance Ready — Claim at REO Office',
                'summary' => $protocol->reoc_code
                    ? "Cleared under {$protocol->reoc_code}. Claim your official signed Ethics Clearance Certificate and Cover Letter in person at the WMSU Research Ethics Office (2nd Floor, Research Center Building, Campus A)."
                    : 'Your protocol is approved. Open your workspace for REO office claiming instructions and pickup schedule.',
                'cta_label' => 'Ethics Clearance Ready — Claim at REO Office',
                'cta_url' => $workspaceUrl . '#clearance-claim-notice',
            ],
            ProtocolStatus::Disapproved => [
                'tone' => 'danger',
                'requires_action' => false,
                'label' => 'Protocol Disapproved',
                'summary' => 'Open your workspace to read the Committee Chair decision rationale.',
                'cta_label' => 'View Decision',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::PendingIntake, ProtocolStatus::IncompleteResubmitted => [
                'tone' => 'info',
                'requires_action' => false,
                'label' => 'Queued for Secretariat Intake',
                'summary' => 'The REO Secretariat is screening your documents, Official Receipt, and CV classification.',
                'cta_label' => 'View Workspace',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::AwaitingClassification, ProtocolStatus::NeedsReviewer => [
                'tone' => 'info',
                'requires_action' => false,
                'label' => 'Committee Classification & Assignment',
                'summary' => 'Hardcopy received. Your protocol is being classified and assigned to ethics reviewers.',
                'cta_label' => 'Track Status',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::UnderReview, ProtocolStatus::ReviewingRevisions => [
                'tone' => 'info',
                'requires_action' => false,
                'label' => 'Under Ethics Review',
                'summary' => 'Assigned ethics reviewers are evaluating your study dossier under double-blind SOPs.',
                'cta_label' => 'View Dossier',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::RevisionSubmitted => [
                'tone' => 'info',
                'requires_action' => false,
                'label' => 'Revision Pre-Check in Progress',
                'summary' => 'Secretariat is verifying your submitted revision files before routing to reviewers or Chair.',
                'cta_label' => 'View Submission',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::ReadyForChairDecision => [
                'tone' => 'info',
                'requires_action' => false,
                'label' => 'Awaiting Committee Chair Verdict',
                'summary' => 'Review evaluation is complete. Your protocol is on the Committee Chair Signatory Desk.',
                'cta_label' => 'View Status',
                'cta_url' => $workspaceUrl,
            ],
            ProtocolStatus::Withdrawn => [
                'tone' => 'neutral',
                'requires_action' => false,
                'label' => 'Protocol Withdrawn',
                'summary' => 'This protocol submission has been withdrawn and archived.',
                'cta_label' => 'View Record',
                'cta_url' => $workspaceUrl,
            ],
        };
    }
}
