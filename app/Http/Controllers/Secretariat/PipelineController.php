<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\DocumentScope;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Secretariat\AssignReviewersRequest;
use App\Http\Requests\Secretariat\LogHardcopyRequest;
use App\Http\Requests\Secretariat\RevertStatusRequest;
use App\Models\DocumentRequirement;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\User;
use App\Services\ProtocolStorageService;
use App\Services\ProtocolWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class PipelineController extends Controller
{
    /**
     * Clean, mutually exclusive protocol pipeline stages.
     *
     * @var list<string>
     */
    private const PIPELINE_TABS = [
        'awaiting_hardcopy',
        'awaiting_classification',
        'needs_reviewer',
        'under_review',
        'revision_submitted',
        'reviewing_revisions',
        'ready_for_chair_decision',
        'approved',
        'disapproved',
    ];

    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
        private readonly ProtocolStorageService $storage,
    ) {}

    public function index(Request $request): View
    {
        $tabAliases = [
            'revision_precheck' => 'revision_submitted',
            'ready_for_chair' => 'ready_for_chair_decision',
        ];

        $rawTab = (string) $request->query('tab', '');
        $mappedTab = $tabAliases[$rawTab] ?? $rawTab;
        $selectedProtocolId = $request->filled('protocol') ? (int) $request->query('protocol') : null;

        $activeTab = in_array($mappedTab, self::PIPELINE_TABS, true)
            ? $mappedTab
            : 'awaiting_hardcopy';

        if ($rawTab === '' && $selectedProtocolId !== null) {
            $focus = Protocol::find($selectedProtocolId);
            if ($focus && in_array($focus->status->value, self::PIPELINE_TABS, true)) {
                $activeTab = $focus->status->value;
            }
        }

        $search = trim((string) $request->query('search', ''));
        $reviewType = (string) $request->query('review_type', '');
        if (! in_array($reviewType, ReviewType::values(), true)) {
            $reviewType = '';
        }

        $rawCounts = Protocol::query()
            ->whereIn('status', self::PIPELINE_TABS)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $tabCounts = [];
        foreach (self::PIPELINE_TABS as $tab) {
            $tabCounts[$tab] = (int) ($rawCounts[$tab] ?? 0);
        }

        $query = Protocol::query()
            ->where('status', $activeTab)
            ->with([
                'researcher.user',
                'researcher.college',
                'reviewerAssignments.reviewer',
                'latestRevision',
                'appointments',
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

        $availableReviewers = User::query()
            ->where('role', UserRole::Reviewer->value)
            ->where('is_active', true)
            ->with('reviewer')
            ->withCount([
                'reviewerAssignments as active_assignments_count' => static fn ($q) => $q->where('status', '!=', 'completed'),
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        return view('secretariat.pipeline', [
            'protocols' => $protocols,
            'activeTab' => $activeTab,
            'pipelineTabs' => self::PIPELINE_TABS,
            'tabCounts' => $tabCounts,
            'search' => $search,
            'reviewType' => $reviewType,
            'reviewTypes' => ReviewType::cases(),
            'selectedProtocolId' => $selectedProtocolId,
            'availableReviewers' => $availableReviewers,
        ]);
    }

    public function show(Request $request, Protocol $protocol): View
    {
        Gate::authorize('view', $protocol);

        $protocol->load([
            'researcher.user',
            'researcher.college',
            'researcher.department',
            'researcher.program',
            'researchCategory',
            'orVerifier',
            'hardcopyReceiver',
            'revisions.screener',
            'documents.requirement',
            'documents.revision',
            'documents.uploader',
            'documents.reviewerRemarks.reviewer',
            'reviewerAssignments.reviewer.reviewer',
            'reviewerAssignments.assigner',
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

        $viewerDocuments = $orderedDocuments
            ->map(fn (ProtocolDocument $doc): array => $this->formatDocumentForViewer($doc))
            ->values()
            ->all();

        $officialDocuments = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope->isOfficialCommitteeOutput())
            ->values();

        $reviewerEvaluationDocuments = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope === DocumentScope::ReviewerEvaluation)
            ->values();

        $existingRecommendationLetters = $orderedDocuments
            ->filter(static fn (ProtocolDocument $d): bool => $d->role_scope === DocumentScope::RecommendationLetter)
            ->map(fn (ProtocolDocument $d): array => $this->formatDocumentForViewer($d))
            ->values()
            ->all();

        $effectiveReviewType = $protocol->review_type !== ReviewType::Unassigned
            ? $protocol->review_type
            : ReviewType::Expedited;

        $compiledReviewerNotes = $this->compileAnonymizedReviewerFeedback($protocol, $orderedDocuments);
        $prefilledNotes = $this->mergeRecommendationNotes($protocol->chair_synthesis_notes, $compiledReviewerNotes);

        $recLetterAlreadyIssuedForRound = $this->workflow->hasRecommendationLetterForCurrentRound($protocol);
        $allReviewersApproved = $this->workflow->allAssignedReviewersApproved($protocol);
        $anyReviewerRequestedModifications = $this->workflow->anyReviewerRequestedModifications($protocol);

        $canGenerateRecLetter = Gate::allows('sendRecommendationLetter', $protocol)
            && ! ($protocol->status === ProtocolStatus::ReadyForChairDecision && $allReviewersApproved);

        $recommendationLetterForm = [
            'title' => $protocol->study_title,
            'review_type' => $effectiveReviewType->label(),
            'num_sets' => '2',
            'envelope_type' => 'Brown',
            'extra_notes' => $prefilledNotes,
            'compiled_reviewer_notes' => $compiledReviewerNotes,
            'can_generate' => $canGenerateRecLetter,
            'already_issued_for_round' => $recLetterAlreadyIssuedForRound,
            'current_round' => (int) $protocol->current_revision_round,
            'all_reviewers_approved' => $allReviewersApproved,
            'any_reviewer_requested_modifications' => $anyReviewerRequestedModifications,
            'action_url' => route('committee.protocols.recommendation_letter', $protocol),
            'existing_letters' => $existingRecommendationLetters,
        ];

        $assignedIds = $protocol->reviewerAssignments->pluck('reviewer_id')->all();
        $researcherUserId = $protocol->researcher?->user_id;

        $availableReviewers = User::query()
            ->where('role', UserRole::Reviewer->value)
            ->where('is_active', true)
            ->when($researcherUserId !== null, static fn ($q) => $q->where('id', '!=', $researcherUserId))
            ->with('reviewer')
            ->withCount([
                'reviewerAssignments as active_assignments_count' => static fn ($q) => $q->where('status', '!=', 'completed'),
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->map(static function (User $rev) use ($assignedIds): User {
                $rev->setAttribute('already_assigned', in_array($rev->id, $assignedIds, true));

                return $rev;
            });

        $revertibleStatuses = array_values(array_filter(
            ProtocolStatus::cases(),
            static fn (ProtocolStatus $status): bool => $status !== $protocol->status && ! $status->isTerminal()
        ));

        return view('secretariat.protocol_workspace', [
            'protocol' => $protocol,
            'viewerDocuments' => $viewerDocuments,
            'initialDocumentId' => $viewerDocuments[0]['id'] ?? null,
            'officialDocuments' => $officialDocuments,
            'reviewerEvaluationDocuments' => $reviewerEvaluationDocuments,
            'reviewerAssignments' => $protocol->reviewerAssignments,
            'availableReviewers' => $availableReviewers,
            'revisions' => $protocol->revisions,
            'feedbacks' => $protocol->feedbacks,
            'auditLogs' => $protocol->auditLogs,
            'appointments' => $protocol->appointments,
            'requirements' => DocumentRequirement::active()->get(),
            'revertibleStatuses' => $revertibleStatuses,
            'canRevert' => ! $protocol->status->isTerminal(),
            'recommendationLetterForm' => $recommendationLetterForm,
            'allReviewersApproved' => $allReviewersApproved,
            'anyReviewerRequestedModifications' => $anyReviewerRequestedModifications,
            'recLetterAlreadyIssuedForRound' => $recLetterAlreadyIssuedForRound,
        ]);
    }

    public function logHardcopy(LogHardcopyRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('logHardcopy', $protocol);

        try {
            $updated = $this->workflow->logHardcopyReceived(
                protocol: $protocol,
                secretariat: $request->user(),
                notes: $request->validated('notes'),
            );

            $message = "Hardcopy receipt logged for {$updated->display_code}. Queued for Committee Chair classification.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'status' => $updated->status->value,
                ]);
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->errorResponse($request, $e->getMessage());
        }
    }

    public function assignReviewers(AssignReviewersRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('assignReviewers', $protocol);

        try {
            $updated = $this->workflow->assignReviewers(
                protocol: $protocol,
                actor: $request->user(),
                reviewerUserIds: (array) $request->validated('reviewer_ids'),
            );

            $message = "Reviewer assignment updated for {$updated->display_code}. Newly assigned reviewers have been notified.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'status' => $updated->status->value,
                    'assigned_count' => $updated->reviewerAssignments->count(),
                ]);
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->errorResponse($request, $e->getMessage());
        }
    }

    public function revert(RevertStatusRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('revertStatus', $protocol);

        try {
            $target = ProtocolStatus::from((string) $request->validated('target_status'));
            $updated = $this->workflow->revertStatus(
                protocol: $protocol,
                actor: $request->user(),
                targetStatus: $target,
                reason: (string) $request->validated('reason'),
            );

            $message = "Protocol {$updated->display_code} status reverted to {$updated->status->label()} and recorded in audit log.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'status' => $updated->status->value,
                ]);
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->errorResponse($request, $e->getMessage());
        }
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
            'remarks_count' => $doc->reviewerRemarks->count(),
        ];
    }

    /**
     * Compile SOP 4.3 anonymized reviewer summaries and per-document annotations
     * so Secretariat can pre-populate and edit Recommendation Letter notes cleanly
     * without ever leaking real reviewer identities into researcher-facing PDFs.
     *
     * @param  \Illuminate\Support\Collection<int, ProtocolDocument>  $orderedDocuments
     */
    private function compileAnonymizedReviewerFeedback(Protocol $protocol, $orderedDocuments): string
    {
        $sections = [];

        foreach ($protocol->reviewerAssignments->sortBy('blind_slot_number') as $assignment) {
            $lines = [];
            $summary = trim((string) ($assignment->summary_remarks ?? ''));
            if ($summary !== '') {
                $decisionTag = $assignment->decision
                    ? ' (' . ucwords(str_replace('_', ' ', (string) $assignment->decision)) . ')'
                    : '';
                $lines[] = "Summary{$decisionTag}: {$summary}";
            }

            foreach ($orderedDocuments as $doc) {
                $remark = $doc->reviewerRemarks->firstWhere('reviewer_id', $assignment->reviewer_id);
                if ($remark && trim((string) $remark->remarks) !== '') {
                    $actionTag = $remark->action_required ? ' [Action Required]' : '';
                    $slotName = $doc->slot_label_snapshot ?: $doc->original_filename;
                    $lines[] = "- {$slotName} (v{$doc->version}){$actionTag}: " . trim((string) $remark->remarks);
                }
            }

            if (! empty($lines)) {
                $sections[] = $assignment->blind_label . ":\n" . implode("\n", $lines);
            }
        }

        return implode("\n\n", $sections);
    }

    private function mergeRecommendationNotes(?string $chairNotes, string $compiledReviewerNotes): string
    {
        $chair = trim((string) ($chairNotes ?? ''));
        $compiled = trim($compiledReviewerNotes);

        if ($chair !== '' && $compiled !== '') {
            if (str_contains($chair, $compiled)) {
                return $chair;
            }

            return $chair . "\n\n" . $compiled;
        }

        return $chair !== '' ? $chair : $compiled;
    }

    private function errorResponse(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => false,
                'message' => $message,
            ], 422);
        }

        return back()->with('error', $message);
    }
}
