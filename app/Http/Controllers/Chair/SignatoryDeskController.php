<?php

namespace App\Http\Controllers\Chair;

use App\Enums\DocumentScope;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reviewer\RsvpMeetingRequest;
use App\Models\Meeting;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\ProtocolReviewerAssignment;
use App\Services\ProtocolStorageService;
use App\Services\ProtocolWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class SignatoryDeskController extends Controller
{
    /**
     * @var list<string>
     */
    private const DESK_TABS = [
        'awaiting_classification',
        'ready_for_chair_decision',
        'waiting_for_revision',
        'approved',
        'disapproved',
    ];

    public function __construct(
        private readonly ProtocolStorageService $storage,
        private readonly ProtocolWorkflowService $workflow,
    ) {}

    public function index(Request $request): View
    {
        $tabAliases = [
            'classification' => 'awaiting_classification',
            'deliberation' => 'ready_for_chair_decision',
            'ready_for_chair' => 'ready_for_chair_decision',
        ];

        $rawTab = (string) $request->query('tab', '');
        $mappedTab = $tabAliases[$rawTab] ?? $rawTab;
        $selectedProtocolId = $request->filled('protocol') ? (int) $request->query('protocol') : null;

        $activeTab = in_array($mappedTab, self::DESK_TABS, true)
            ? $mappedTab
            : 'awaiting_classification';

        if ($rawTab === '' && $selectedProtocolId !== null) {
            $focus = Protocol::find($selectedProtocolId);
            if ($focus && in_array($focus->status->value, self::DESK_TABS, true)) {
                $activeTab = $focus->status->value;
            }
        }

        $search = trim((string) $request->query('search', ''));
        $reviewType = (string) $request->query('review_type', '');
        if (! in_array($reviewType, ReviewType::values(), true)) {
            $reviewType = '';
        }

        $rawCounts = Protocol::query()
            ->whereIn('status', self::DESK_TABS)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $tabCounts = [];
        foreach (self::DESK_TABS as $tab) {
            $tabCounts[$tab] = (int) ($rawCounts[$tab] ?? 0);
        }

        $approvedThisYear = Protocol::query()
            ->where('status', ProtocolStatus::Approved->value)
            ->whereBetween('approved_at', [now()->startOfYear(), now()->endOfYear()])
            ->count();

        $kpis = [
            'awaiting_classification' => $tabCounts['awaiting_classification'],
            'ready_for_decision' => $tabCounts['ready_for_chair_decision'],
            'waiting_for_revision' => $tabCounts['waiting_for_revision'],
            'approved_this_year' => $approvedThisYear,
            'approved_total' => $tabCounts['approved'],
            'disapproved_total' => $tabCounts['disapproved'],
        ];

        $query = Protocol::query()
            ->where('status', $activeTab)
            ->with([
                'researcher.user',
                'researcher.college',
                'reviewerAssignments.reviewer',
                'officialDocuments',
                'latestRevision',
            ]);

        if ($reviewType !== '') {
            $query->where('review_type', $reviewType);
        }

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('protocol_code', 'like', $like)
                    ->orWhere('reoc_code', 'like', $like)
                    ->orWhere('study_title', 'like', $like)
                    ->orWhere('category_name_snapshot', 'like', $like)
                    ->orWhereHas('researcher.user', function ($uq) use ($like): void {
                        $uq->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like);
                    });
            });
        }

        $protocols = $query
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('chair.desk', [
            'protocols' => $protocols,
            'activeTab' => $activeTab,
            'deskTabs' => self::DESK_TABS,
            'tabCounts' => $tabCounts,
            'kpis' => $kpis,
            'search' => $search,
            'reviewType' => $reviewType,
            'reviewTypes' => ReviewType::cases(),
            'selectedProtocolId' => $selectedProtocolId,
        ]);
    }

    public function show(Request $request, Protocol $protocol): View
    {
        Gate::authorize('view', $protocol);

        $chair = $request->user()->loadMissing('committeeMember');

        $protocol->load([
            'researcher.user',
            'researcher.college',
            'researcher.department',
            'researcher.program',
            'researchCategory',
            'revisions.screener',
            'documents.requirement',
            'documents.revision',
            'documents.uploader',
            'documents.reviewerRemarks.reviewer',
            'reviewerAssignments.reviewer.reviewer',
            'feedbacks.author',
            'auditLogs.actor',
            'appointments.scheduler',
            'agendaItems.meeting',
        ]);

        $orderedDocuments = $protocol->documents
            ->sortByDesc(static fn (ProtocolDocument $d): array => [
                $d->is_current ? 1 : 0,
                $d->revision?->round_number ?? 0,
                $d->id,
            ])
            ->values();

        // Main protocol dossier & official documents for reoDocumentViewer
        $viewerDocuments = $orderedDocuments
            ->map(fn (ProtocolDocument $doc): array => $this->formatDocumentForViewer($doc))
            ->values()
            ->all();

        $evaluationDocsByReviewer = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope === DocumentScope::ReviewerEvaluation)
            ->groupBy('uploaded_by');

        // Build side-by-side reviewer evaluation comparison matrix (Chair sees real reviewer identities)
        $reviewerEvaluations = $protocol->reviewerAssignments
            ->map(function (ProtocolReviewerAssignment $assignment) use ($orderedDocuments, $evaluationDocsByReviewer): array {
                $reviewerId = $assignment->reviewer_id;

                $documentRemarks = [];
                foreach ($orderedDocuments as $doc) {
                    $remark = $doc->reviewerRemarks->firstWhere('reviewer_id', $reviewerId);
                    if ($remark) {
                        $documentRemarks[] = [
                            'document_id' => $doc->id,
                            'slot_label' => $doc->slot_label_snapshot,
                            'original_filename' => $doc->original_filename,
                            'version' => $doc->version,
                            'remarks' => $remark->remarks,
                            'action_required' => $remark->action_required,
                            'updated_at' => $remark->updated_at?->format('M j, Y g:i A'),
                        ];
                    }
                }

                $evalFiles = ($evaluationDocsByReviewer->get($reviewerId) ?? collect())
                    ->map(fn (ProtocolDocument $d): array => $this->formatDocumentForViewer($d))
                    ->values()
                    ->all();

                return [
                    'assignment_id' => $assignment->id,
                    'reviewer_id' => $reviewerId,
                    'blind_slot_number' => $assignment->blind_slot_number,
                    'blind_label' => $assignment->blind_label,
                    'reviewer_name' => $assignment->reviewer?->full_name ?? $assignment->blind_label,
                    'reviewer_email' => $assignment->reviewer?->email,
                    'expertise' => $assignment->reviewer?->reviewer?->expertise,
                    'affiliation' => $assignment->reviewer?->reviewer?->affiliation,
                    'status' => $assignment->status,
                    'is_completed' => $assignment->isCompleted(),
                    'decision' => $assignment->decision,
                    'summary_remarks' => $assignment->summary_remarks,
                    'revision_round' => $assignment->revision_round,
                    'completed_at' => $assignment->completed_at?->format('M j, Y g:i A'),
                    'document_remarks' => $documentRemarks,
                    'evaluation_files' => $evalFiles,
                ];
            })
            ->values()
            ->all();

        $existingLetters = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope === DocumentScope::RecommendationLetter)
            ->map(fn (ProtocolDocument $d): array => $this->formatDocumentForViewer($d))
            ->values()
            ->all();

        $existingCertificates = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope === DocumentScope::ClearanceCertificate)
            ->map(fn (ProtocolDocument $d): array => $this->formatDocumentForViewer($d))
            ->values()
            ->all();

        $existingCoverLetters = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope === DocumentScope::CoverLetter)
            ->map(fn (ProtocolDocument $d): array => $this->formatDocumentForViewer($d))
            ->values()
            ->all();

        $effectiveReviewType = $protocol->review_type !== ReviewType::Unassigned
            ? $protocol->review_type
            : ReviewType::Expedited;

        $approvedDate = $protocol->approved_at ?? now();
        $expiresDate = $protocol->expires_at ?? $approvedDate->copy()->addYears((int) config('reo.certificate.validity_years', 1));
        $suggestedReocCode = $protocol->reoc_code ?: sprintf(
            '%s-%s-%s-%04d',
            (string) config('reo.certificate.code_prefix', 'REO'),
            now()->format('Y'),
            $effectiveReviewType->shortCode(),
            $protocol->id
        );

        $compiledReviewerNotes = $this->compileAnonymizedReviewerFeedback($reviewerEvaluations);
        $chairNotes = trim((string) ($protocol->chair_synthesis_notes ?? ''));
        $prefilledNotes = $chairNotes !== '' && $compiledReviewerNotes !== ''
            ? (str_contains($chairNotes, $compiledReviewerNotes) ? $chairNotes : $chairNotes . "\n\n" . $compiledReviewerNotes)
            : ($chairNotes !== '' ? $chairNotes : $compiledReviewerNotes);

        $recLetterAlreadyIssuedForRound = $this->workflow->hasRecommendationLetterForCurrentRound($protocol);
        $allReviewersApproved = $this->workflow->allAssignedReviewersApproved($protocol);
        $anyReviewerRequestedModifications = $this->workflow->anyReviewerRequestedModifications($protocol);

        $recommendationLetterForm = [
            'title' => $protocol->study_title,
            'review_type' => $effectiveReviewType->label(),
            'num_sets' => '2',
            'envelope_type' => 'Brown',
            'extra_notes' => $prefilledNotes,
            'compiled_reviewer_notes' => $compiledReviewerNotes,
            'can_generate' => Gate::allows('generateRecommendationLetter', $protocol),
            'already_issued_for_round' => $recLetterAlreadyIssuedForRound,
            'current_round' => (int) $protocol->current_revision_round,
            'all_reviewers_approved' => $allReviewersApproved,
            'any_reviewer_requested_modifications' => $anyReviewerRequestedModifications,
            'action_url' => route('committee.protocols.recommendation_letter', $protocol),
            'existing_letters' => $existingLetters,
        ];

        $certificateStudio = [
            'can_issue' => $protocol->status === ProtocolStatus::Approved && Gate::allows('issueCertificate', $protocol),
            'template_pathway' => $effectiveReviewType->value,
            'template_label' => $effectiveReviewType->label(),
            'certificate_title' => $effectiveReviewType->certificateTitle(),
            'reoc_code' => $suggestedReocCode,
            'study_title' => $protocol->study_title,
            'researcher_names' => $protocol->researcher?->user?->full_name ?? '',
            'protocol_version' => 'Version ' . max(1, $protocol->current_revision_round + 1),
            'approved_at' => $approvedDate->format('Y-m-d'),
            'expires_at' => $expiresDate->format('Y-m-d'),
            'signatory_name' => $chair->committeeMember?->formatted_signatory_name ?: $chair->full_name,
            'signatory_title' => $chair->committeeMember?->position_label ?: (string) config('reo.certificate.default_chair_title'),
            'existing_certificates' => $existingCertificates,
            'existing_cover_letters' => $existingCoverLetters,
        ];

        return view('chair.protocol_workspace', [
            'protocol' => $protocol,
            'viewerDocuments' => $viewerDocuments,
            'initialDocumentId' => $viewerDocuments[0]['id'] ?? null,
            'reviewerEvaluations' => $reviewerEvaluations,
            'chairSynthesisNotes' => $protocol->chair_synthesis_notes ?? '',
            'recommendationLetterForm' => $recommendationLetterForm,
            'certificateStudio' => $certificateStudio,
            'canClassify' => Gate::allows('classify', $protocol),
            'canIssueVerdict' => Gate::allows('issueVerdict', $protocol),
            'allReviewersApproved' => $allReviewersApproved,
            'anyReviewerRequestedModifications' => $anyReviewerRequestedModifications,
            'recLetterAlreadyIssuedForRound' => $recLetterAlreadyIssuedForRound,
            'reviewTypeOptions' => [
                ReviewType::Exempt,
                ReviewType::Expedited,
                ReviewType::FullBoard,
            ],
            'revisions' => $protocol->revisions,
            'feedbacks' => $protocol->feedbacks,
            'auditLogs' => $protocol->auditLogs,
            'appointments' => $protocol->appointments,
        ]);
    }

    public function meetings(Request $request): View
    {
        Gate::authorize('viewAny', Meeting::class);

        $meetings = Meeting::query()
            ->with([
                'creator',
                'agendaItems.protocol.researcher.user',
                'attendees.user',
            ])
            ->orderByDesc('meeting_date')
            ->paginate(15)
            ->withQueryString();

        return view('chair.meetings', [
            'meetings' => $meetings,
            'currentUserId' => $request->user()->id,
        ]);
    }

    public function rsvpMeeting(RsvpMeetingRequest $request, Meeting $meeting): JsonResponse|RedirectResponse
    {
        Gate::authorize('rsvp', $meeting);

        $attendee = $meeting->attendees()
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $attendee->forceFill([
            'status' => (string) $request->validated('status'),
            'remarks' => $request->validated('remarks'),
        ])->save();

        $message = "RSVP updated to {$attendee->status} for \"{$meeting->title}\".";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message, 'status' => $attendee->status]);
        }

        return back()->with('success', $message);
    }

    /**
     * Compile SOP 4.3 anonymized reviewer summaries and per-document annotations
     * for pre-populating the Chair Recommendation Letter studio without leaking reviewer PII.
     *
     * @param  list<array<string, mixed>>  $reviewerEvaluations
     */
    private function compileAnonymizedReviewerFeedback(array $reviewerEvaluations): string
    {
        $sections = [];

        foreach ($reviewerEvaluations as $eval) {
            $lines = [];
            $summary = trim((string) ($eval['summary_remarks'] ?? ''));
            if ($summary !== '') {
                $decisionTag = ! empty($eval['decision'])
                    ? ' (' . ucwords(str_replace('_', ' ', (string) $eval['decision'])) . ')'
                    : '';
                $lines[] = "Summary{$decisionTag}: {$summary}";
            }

            foreach ((array) ($eval['document_remarks'] ?? []) as $docRem) {
                $text = trim((string) ($docRem['remarks'] ?? ''));
                if ($text !== '') {
                    $actionTag = ! empty($docRem['action_required']) ? ' [Action Required]' : '';
                    $slotName = $docRem['slot_label'] ?: $docRem['original_filename'];
                    $ver = (int) ($docRem['version'] ?? 1);
                    $lines[] = "- {$slotName} (v{$ver}){$actionTag}: {$text}";
                }
            }

            if (! empty($lines)) {
                $sections[] = ($eval['blind_label'] ?? 'Reviewer') . ":\n" . implode("\n", $lines);
            }
        }

        return implode("\n\n", $sections);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDocumentForViewer(ProtocolDocument $doc): array
    {
        $baseServeUrl = Route::has('documents.serve')
            ? route('documents.serve', $doc)
            : url("/documents/{$doc->id}/serve");

        $isR2 = $this->storage->isR2Disk($doc->disk);
        $officeEmbedUrl = null;
        $previewMode = 'inline';
        $isSignedPublicUrl = false;

        if ($doc->isWord()) {
            if ($isR2) {
                $presigned = $this->storage->createPresignedGetUrl($doc, false);
                if ($presigned !== null) {
                    $officeEmbedUrl = 'https://view.officeapps.live.com/op/embed.aspx?src=' . urlencode($presigned);
                    $previewMode = 'office_online';
                    $isSignedPublicUrl = true;
                } else {
                    $previewMode = 'download_only';
                }
            } else {
                $previewMode = 'download_only';
            }
        }

        return [
            'id' => $doc->id,
            'document_requirement_id' => $doc->document_requirement_id,
            'slot_label' => $doc->slot_label_snapshot,
            'role_scope' => $doc->role_scope->value,
            'role_scope_label' => $doc->role_scope->label(),
            'original_filename' => $doc->original_filename,
            'extension' => strtolower((string) $doc->extension),
            'size_bytes' => $doc->size_bytes,
            'human_size' => $doc->human_size,
            'version' => $doc->version,
            'revision_round' => $doc->revision?->round_number ?? 0,
            'is_current' => $doc->is_current,
            'preview_url' => $baseServeUrl,
            'download_url' => $baseServeUrl . '?download=1',
            'office_embed_url' => $officeEmbedUrl,
            'preview_mode' => $previewMode,
            'is_signed_public_url' => $isSignedPublicUrl,
            'is_downloadable' => true,
            'uploader_name' => $doc->uploader?->full_name,
            'uploaded_at' => $doc->created_at?->toIso8601String(),
        ];
    }
}
