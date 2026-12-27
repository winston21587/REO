<?php

namespace App\Http\Controllers\Researcher;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\RevisionStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Researcher\AttachProtocolDocumentRequest;
use App\Http\Requests\Researcher\CorrectCvClassificationRequest;
use App\Http\Requests\Researcher\StoreOrRequest;
use App\Http\Requests\Researcher\SubmitRevisionRequest;
use App\Models\DocumentRequirement;
use App\Models\Protocol;
use App\Models\ProtocolAuditLog;
use App\Models\ProtocolDocument;
use App\Models\ProtocolFeedback;
use App\Models\ProtocolReviewerAssignment;
use App\Models\ResearchCategory;
use App\Models\ReviewerDocumentRemark;
use App\Models\StagedUpload;
use App\Models\User;
use App\Services\ProtocolStorageService;
use App\Services\ProtocolWorkflowService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class RevisionWorkspaceController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
        private readonly ProtocolStorageService $storage,
    ) {}

    public function show(Request $request, Protocol $protocol): View
    {
        $this->authorize('view', $protocol);

        /** @var User $user */
        $user = $request->user();

        $protocol->load([
            'researchCategory',
            'revisions' => fn ($q) => $q->orderByDesc('round_number'),
            'appointments' => fn ($q) => $q->orderByDesc('appointment_date'),
            // SOP 4.3: Select ONLY blind slot metadata; NEVER eager-load reviewer User PII
            'reviewerAssignments' => fn ($q) => $q->select([
                'id',
                'protocol_id',
                'reviewer_id',
                'revision_round',
                'blind_slot_number',
                'status',
                'decision',
                'summary_remarks',
                'completed_at',
            ])->orderBy('blind_slot_number'),
        ]);

        // Map internal reviewer_id -> SOP 4.3 anonymous slot number ("Reviewer 1", "Reviewer 2")
        $slotByReviewerId = [];
        foreach ($protocol->reviewerAssignments as $assignment) {
            $slotByReviewerId[(int) $assignment->reviewer_id] = (int) ($assignment->blind_slot_number ?: 1);
        }

        // Load strictly researcher-visible documents:
        // NEVER confidential reviewer_evaluation sheets, and NEVER physical-claim-only certification PDFs
        // (ClearanceCertificate & CoverLetter are strictly claimed in person at the REO office).
        // Recommendation Letters remain viewable & downloadable by the researcher.
        $hiddenFromResearcherScopes = [
            DocumentScope::ReviewerEvaluation->value,
            DocumentScope::ClearanceCertificate->value,
            DocumentScope::CoverLetter->value,
        ];

        $visibleDocuments = $protocol->documents()
            ->with(['revision', 'requirement', 'reviewerRemarks'])
            ->where('is_visible_to_researcher', true)
            ->whereNotIn('role_scope', $hiddenFromResearcherScopes)
            ->orderByDesc('is_current')
            ->orderByDesc('version')
            ->orderBy('id')
            ->get()
            ->filter(fn (ProtocolDocument $doc): bool => $user->can('view', $doc))
            ->values();

        $officialLetters = $visibleDocuments
            ->filter(static fn (ProtocolDocument $doc): bool => $doc->role_scope === DocumentScope::RecommendationLetter)
            ->values();

        $hasCertificateDocuments = $protocol->documents()
            ->whereIn('role_scope', [
                DocumentScope::ClearanceCertificate->value,
                DocumentScope::CoverLetter->value,
            ])
            ->where('is_current', true)
            ->exists();

        $pickupAppointment = $protocol->appointments
            ->first(static function ($appt): bool {
                $stage = strtolower(trim((string) ($appt->stage ?? '')));

                return in_array($stage, ['certificate pickup', 'certificate_pickup'], true)
                    && $appt->status !== 'cancelled';
            });

        $clearanceClaimNotice = null;
        if ($protocol->status === ProtocolStatus::Approved || $hasCertificateDocuments) {
            $clearanceClaimNotice = [
                'is_ready' => $hasCertificateDocuments,
                'reoc_code' => $protocol->reoc_code ?: $protocol->display_code,
                'review_type_label' => $protocol->review_type->label(),
                'certificate_title' => $protocol->review_type->certificateTitle(),
                'approved_at' => $protocol->approved_at,
                'expires_at' => $protocol->expires_at,
                'pickup_appointment' => $pickupAppointment ? [
                    'date' => $pickupAppointment->appointment_date,
                    'formatted_date' => $pickupAppointment->appointment_date?->format('F j, Y'),
                    'formatted_time' => $pickupAppointment->appointment_date?->format('g:i A'),
                    'status' => $pickupAppointment->status,
                    'notes' => $pickupAppointment->notes,
                ] : null,
                'office_location' => '2nd Floor, Research Center Building (Campus A), WMSU, Normal Road, Baliwasan, Zamboanga City',
                'office_hours' => 'Mon–Fri 8:00 AM–6:00 PM · Sat 10:00 AM–3:00 PM',
            ];
        }

        $currentDocuments = $visibleDocuments
            ->filter(static fn (ProtocolDocument $doc): bool => $doc->is_current && ! $doc->role_scope->isOfficialCommitteeOutput())
            ->values();

        $draftDocuments = $visibleDocuments
            ->filter(static fn (ProtocolDocument $doc): bool => $doc->revision?->status === RevisionStatus::Draft)
            ->values();

        $documentsByRound = $visibleDocuments
            ->groupBy(static fn (ProtocolDocument $doc): int => (int) ($doc->revision?->round_number ?? 0))
            ->sortKeysDesc();

        // Build strictly anonymized reviewer remarks list (blind_slot_number ONLY — ZERO names/emails/IDs)
        $anonymizedReviewerRemarks = [];
        foreach ($visibleDocuments as $doc) {
            foreach ($doc->reviewerRemarks as $remark) {
                $slot = $slotByReviewerId[(int) $remark->reviewer_id] ?? 1;
                $anonymizedReviewerRemarks[] = [
                    'id' => $remark->id,
                    'blind_label' => "Reviewer {$slot}",
                    'blind_slot_number' => $slot,
                    'protocol_document_id' => $doc->id,
                    'slot_label' => $doc->slot_label_snapshot,
                    'original_filename' => $doc->original_filename,
                    'revision_round' => (int) ($doc->revision?->round_number ?? 0),
                    'remarks' => $remark->remarks,
                    'action_required' => (bool) $remark->action_required,
                    'updated_at' => $remark->updated_at?->toIso8601String(),
                ];
            }
        }

        // Anonymized completed reviewer summaries (only shown once committee has requested revisions or issued a verdict)
        $exposeReviewerSummaries = in_array($protocol->status, [
            ProtocolStatus::WaitingForRevision,
            ProtocolStatus::RevisionSubmitted,
            ProtocolStatus::ReviewingRevisions,
            ProtocolStatus::Approved,
            ProtocolStatus::Disapproved,
        ], true);

        $anonymizedReviewerSummaries = $exposeReviewerSummaries
            ? $protocol->reviewerAssignments
                ->filter(static fn (ProtocolReviewerAssignment $a): bool => $a->isCompleted() && filled($a->summary_remarks))
                ->map(static fn (ProtocolReviewerAssignment $a): array => [
                    'blind_label' => $a->blind_label,
                    'blind_slot_number' => (int) ($a->blind_slot_number ?: 1),
                    'revision_round' => (int) $a->revision_round,
                    'summary_remarks' => $a->summary_remarks,
                    'completed_at' => $a->completed_at?->toIso8601String(),
                ])
                ->values()
                ->all()
            : [];

        $requirements = DocumentRequirement::active()->get();
        $orRequirement = $requirements->first(static function (DocumentRequirement $req): bool {
            $slug = strtolower((string) ($req->slug ?? ''));
            $name = strtolower((string) ($req->name ?? ''));

            return str_contains($slug, 'official-receipt') || str_contains($name, 'official receipt');
        });
        $orRequirementId = $orRequirement?->id ? (int) $orRequirement->id : null;

        // Exclude Official Receipt (OR) from the generic "Upload Missing or Revised Files" selector
        // because Official Receipt already has its own unified OR card (OR number + file upload).
        $uploadableRequirements = $requirements
            ->reject(static fn (DocumentRequirement $req): bool => $orRequirementId !== null && (int) $req->id === $orRequirementId)
            ->values();

        // Researcher-visible feedback records (Secretariat & Chair; author role label only, never reviewer PII)
        $feedbackModels = $protocol->feedbacks()
            ->where('is_visible_to_researcher', true)
            ->with('revision:id,round_number,status')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        // Determine intake clearance cutoffs so pre-hardcopy deficiencies NEVER leak into post-intake revisions.
        $intakeClearLogs = $protocol->auditLogs()
            ->whereIn('to_status', [
                ProtocolStatus::IncompleteResubmitted->value,
                ProtocolStatus::AwaitingHardcopy->value,
            ])
            ->get(['id', 'to_status', 'metadata', 'created_at']);

        $lastIntakeClearedAt = $intakeClearLogs->max('created_at');
        $resolvedDeficiencyIdsFromAudit = $intakeClearLogs
            ->flatMap(static fn (ProtocolAuditLog $log): array => array_map('intval', (array) ($log->metadata['resolved_intake_deficiency_ids'] ?? [])))
            ->unique()
            ->values()
            ->all();
        $hasAuditDeficiencyTracking = ! empty($resolvedDeficiencyIdsFromAudit);

        $activeIntakeDeficiency = null;
        if ($protocol->status === ProtocolStatus::Incomplete && $protocol->hardcopy_received_at === null) {
            $candidateDeficiency = $feedbackModels->first(static fn (ProtocolFeedback $fb): bool => $fb->category === 'intake_deficiency');
            if ($candidateDeficiency !== null && ! in_array((int) $candidateDeficiency->id, $resolvedDeficiencyIdsFromAudit, true)) {
                $createdAfterClear = true;
                if ($lastIntakeClearedAt !== null && $candidateDeficiency->created_at !== null) {
                    $createdAfterClear = $hasAuditDeficiencyTracking
                        ? $candidateDeficiency->created_at->gte($lastIntakeClearedAt)
                        : $candidateDeficiency->created_at->gt($lastIntakeClearedAt);
                }

                if ($createdAfterClear) {
                    $activeIntakeDeficiency = $candidateDeficiency;
                }
            }
        }

        // Compute missingRequirementIds ONLY while protocol is in Incomplete status from the active intake_deficiency.
        $missingRequirementIds = [];
        $stillMissingRequirementIds = [];
        $resolvedMissingRequirementIds = [];

        if ($protocol->status === ProtocolStatus::Incomplete && $activeIntakeDeficiency !== null) {
            $missingRequirementIds = array_values(array_unique(array_map(
                'intval',
                (array) ($activeIntakeDeficiency->missing_requirement_ids ?? [])
            )));

            $latestFlagAuditId = $protocol->auditLogs()
                ->where('action', 'Flagged Incomplete at Intake')
                ->max('id');

            $postFlagDocIds = $latestFlagAuditId !== null
                ? $protocol->auditLogs()
                    ->where('id', '>', (int) $latestFlagAuditId)
                    ->whereIn('action', ['Document Attached', 'Document Replaced (New Version)'])
                    ->get(['metadata'])
                    ->map(static fn (ProtocolAuditLog $log): ?int => isset($log->metadata['document_id']) ? (int) $log->metadata['document_id'] : null)
                    ->filter()
                    ->values()
                    ->all()
                : [];

            foreach ($missingRequirementIds as $reqId) {
                $uploadedAfterDeficiency = $currentDocuments->contains(
                    static function (ProtocolDocument $doc) use ($reqId, $orRequirementId, $activeIntakeDeficiency, $postFlagDocIds): bool {
                        $matchesReq = ($orRequirementId !== null && $reqId === $orRequirementId)
                            ? ($doc->role_scope === DocumentScope::OfficialReceipt || (int) $doc->document_requirement_id === $reqId)
                            : ((int) $doc->document_requirement_id === $reqId);

                        if (! $matchesReq) {
                            return false;
                        }

                        if (in_array((int) $doc->id, $postFlagDocIds, true)) {
                            return true;
                        }

                        return $doc->created_at !== null
                            && $activeIntakeDeficiency->created_at !== null
                            && $doc->created_at->gt($activeIntakeDeficiency->created_at);
                    }
                );

                if ($uploadedAfterDeficiency) {
                    $resolvedMissingRequirementIds[] = $reqId;
                } else {
                    $stillMissingRequirementIds[] = $reqId;
                }
            }
        }

        // When WaitingForRevision: explicitly clear missingRequirementIds and build activeRevisionDirectives
        // exclusively from the latest recommendation_letter / chair_deliberation / chair_verdict feedbacks for the current cycle.
        $activeRevisionDirectives = [];
        if ($protocol->status === ProtocolStatus::WaitingForRevision) {
            $missingRequirementIds = [];
            $stillMissingRequirementIds = [];
            $resolvedMissingRequirementIds = [];

            $lastReviewCycleStartAt = $protocol->auditLogs()
                ->whereIn('to_status', [
                    ProtocolStatus::UnderReview->value,
                    ProtocolStatus::ReviewingRevisions->value,
                    ProtocolStatus::ReadyForChairDecision->value,
                ])
                ->max('created_at');

            $directiveCategories = ['recommendation_letter', 'chair_deliberation', 'chair_verdict', 'revision_screening'];
            $cycleDirectives = $feedbackModels->filter(static function (ProtocolFeedback $fb) use ($directiveCategories, $protocol, $lastReviewCycleStartAt): bool {
                if (! in_array($fb->category, $directiveCategories, true)) {
                    return false;
                }

                $round = $fb->revision?->round_number;
                if ($round !== null && (int) $round >= (int) $protocol->current_revision_round) {
                    return true;
                }

                return $lastReviewCycleStartAt !== null
                    && $fb->created_at !== null
                    && $fb->created_at->gte($lastReviewCycleStartAt);
            });

            if ($cycleDirectives->isEmpty()) {
                $cycleDirectives = $feedbackModels->filter(
                    static fn (ProtocolFeedback $fb): bool => in_array($fb->category, $directiveCategories, true)
                );
            }

            $pickedDirectives = collect();
            $latestRecLetterFeedback = $cycleDirectives->first(static fn (ProtocolFeedback $fb): bool => $fb->category === 'recommendation_letter');
            if ($latestRecLetterFeedback) {
                $pickedDirectives->push($latestRecLetterFeedback);
            }

            $latestChairFeedback = $cycleDirectives->first(static fn (ProtocolFeedback $fb): bool => in_array($fb->category, ['chair_deliberation', 'chair_verdict'], true));
            if ($latestChairFeedback) {
                $pickedDirectives->push($latestChairFeedback);
            }

            $latestScreeningFeedback = $cycleDirectives->first(static fn (ProtocolFeedback $fb): bool => $fb->category === 'revision_screening');
            if ($latestScreeningFeedback && (! $latestRecLetterFeedback || $latestScreeningFeedback->id > $latestRecLetterFeedback->id)) {
                $pickedDirectives->push($latestScreeningFeedback);
            }

            $activeRevisionDirectives = $pickedDirectives
                ->sortByDesc('id')
                ->map(static function (ProtocolFeedback $fb): array {
                    $roleEnum = UserRole::tryFrom((string) $fb->author_role);

                    return [
                        'id' => $fb->id,
                        'category' => $fb->category,
                        'label' => match ($fb->category) {
                            'recommendation_letter' => 'Result of Review / Recommendation Letter',
                            'chair_deliberation', 'chair_verdict' => 'Committee Chair Deliberation',
                            'revision_screening' => 'Secretariat Revision Pre-Check',
                            default => 'Committee Directive',
                        },
                        'author_label' => $roleEnum ? $roleEnum->label() : 'Research Ethics Office',
                        'message' => $fb->message,
                        'created_at' => $fb->created_at?->toIso8601String(),
                    ];
                })
                ->values()
                ->all();
        }

        $orRequestedBySecretariat = $protocol->status === ProtocolStatus::Incomplete
            && $orRequirementId !== null
            && in_array($orRequirementId, $missingRequirementIds, true);
        $orResolvedAfterFlag = $orRequestedBySecretariat
            && in_array($orRequirementId, $resolvedMissingRequirementIds, true);

        $feedbacks = $feedbackModels
            ->map(static function (ProtocolFeedback $fb) use ($activeIntakeDeficiency, $protocol): array {
                $roleEnum = UserRole::tryFrom((string) $fb->author_role);
                $isResolved = match ($fb->category) {
                    'intake_deficiency' => $activeIntakeDeficiency === null || $fb->id !== $activeIntakeDeficiency->id,
                    'or_rejection' => $protocol->or_status !== OrStatus::Rejected,
                    'cv_mismatch' => $protocol->cv_status !== 'invalid',
                    default => false,
                };

                return [
                    'id' => $fb->id,
                    'category' => $fb->category,
                    'author_role' => $fb->author_role,
                    'author_label' => $roleEnum ? $roleEnum->label() : 'Research Ethics Office',
                    'message' => $fb->message,
                    'missing_requirement_ids' => array_values(array_map('intval', (array) ($fb->missing_requirement_ids ?? []))),
                    'revision_round' => $fb->revision?->round_number,
                    'is_resolved' => $isResolved,
                    'created_at' => $fb->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        // JSON descriptors matching reoDocumentViewer in resources/js/app.js
        $viewerDocuments = $visibleDocuments
            ->map(fn (ProtocolDocument $doc): array => $this->formatDocumentDescriptor($doc, $protocol, $user, $slotByReviewerId))
            ->values()
            ->all();

        $requirementsJson = $requirements->map(static fn (DocumentRequirement $req): array => [
            'id' => $req->id,
            'slug' => $req->slug,
            'name' => $req->name,
            'description' => $req->description,
            'file_type' => $req->file_type,
            'allowed_extensions' => $req->allowedExtensions(),
            'is_mandatory' => (bool) $req->is_mandatory,
            'is_multiple' => (bool) $req->is_multiple,
        ])->values()->all();

        $categories = ResearchCategory::active()->get();
        $categoriesByClassification = $categories->groupBy('classification');
        $categoriesJson = $categories->map(static fn (ResearchCategory $cat): array => [
            'id' => $cat->id,
            'classification' => $cat->classification,
            'name' => $cat->name,
            'fee' => (float) $cat->fee,
        ])->values()->all();

        $activeDraftRevision = $protocol->revisions->firstWhere('status', RevisionStatus::Draft);

        $existingDocumentsCount = $currentDocuments->count();
        $existingDocumentsBytes = (int) $currentDocuments->sum('size_bytes');

        $permissions = [
            'canUploadDocuments' => $user->can('uploadDocument', $protocol),
            'canSubmitRevision' => $user->can('submitRevision', $protocol),
            'canUpdateOr' => $user->can('uploadOr', $protocol),
            'canCorrectCv' => $user->can('correctCv', $protocol),
        ];

        $uploadLimits = [
            'maxFileBytes' => (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024),
            'maxFileMb' => (int) config('reo.uploads.max_file_size_mb', 25),
            'maxTotalBytes' => (int) config('reo.uploads.max_total_size_bytes', 150 * 1024 * 1024),
            'maxTotalMb' => (int) config('reo.uploads.max_total_size_mb', 150),
            'maxFiles' => (int) config('reo.uploads.max_files_per_submission', 20),
            'defaultChunkBytes' => (int) config('reo.uploads.local_chunk_size_bytes', 2 * 1024 * 1024),
        ];

        return view('researcher.protocol_workspace', [
            'protocol' => $protocol,
            'visibleDocuments' => $visibleDocuments,
            'currentDocuments' => $currentDocuments,
            'officialLetters' => $officialLetters,
            'clearanceClaimNotice' => $clearanceClaimNotice,
            'draftDocuments' => $draftDocuments,
            'documentsByRound' => $documentsByRound,
            'viewerDocuments' => $viewerDocuments,
            'anonymizedReviewerRemarks' => $anonymizedReviewerRemarks,
            'anonymizedReviewerSummaries' => $anonymizedReviewerSummaries,
            'feedbacks' => $feedbacks,
            'missingRequirementIds' => $missingRequirementIds,
            'stillMissingRequirementIds' => $stillMissingRequirementIds,
            'resolvedMissingRequirementIds' => $resolvedMissingRequirementIds,
            'orRequirementId' => $orRequirementId,
            'orRequestedBySecretariat' => $orRequestedBySecretariat,
            'orResolvedAfterFlag' => $orResolvedAfterFlag,
            'uploadableRequirements' => $uploadableRequirements,
            'activeRevisionDirectives' => $activeRevisionDirectives,
            'latestRecommendationLetter' => $officialLetters->first(),
            'requirements' => $requirements,
            'requirementsJson' => $requirementsJson,
            'categories' => $categories,
            'categoriesByClassification' => $categoriesByClassification,
            'categoriesJson' => $categoriesJson,
            'activeDraftRevision' => $activeDraftRevision,
            'existingDocumentsCount' => $existingDocumentsCount,
            'existingDocumentsBytes' => $existingDocumentsBytes,
            'permissions' => $permissions,
            'uploadLimits' => $uploadLimits,
            'userId' => $user->id,
        ]);
    }

    public function attachDocument(AttachProtocolDocumentRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        $this->authorize('uploadDocument', $protocol);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $staged = StagedUpload::where('token', $validated['token'])
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->first();

        if (! $staged) {
            $message = 'Staged upload could not be found or has not finished uploading.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 422)
                : redirect()->back()->with('error', $message);
        }

        $supersedesId = isset($validated['supersedes_document_id'])
            ? (int) $validated['supersedes_document_id']
            : null;

        if ($supersedesId !== null) {
            $belongs = ProtocolDocument::where('protocol_id', $protocol->id)
                ->whereKey($supersedesId)
                ->where('is_visible_to_researcher', true)
                ->whereNotIn('role_scope', [
                    DocumentScope::ReviewerEvaluation->value,
                    DocumentScope::ClearanceCertificate->value,
                    DocumentScope::CoverLetter->value,
                ])
                ->exists();

            if (! $belongs) {
                $message = 'Selected document to replace does not belong to this protocol.';

                return $request->expectsJson()
                    ? response()->json(['message' => $message], 403)
                    : redirect()->back()->with('error', $message);
            }
        }

        try {
            $doc = $this->workflow->attachStagedDocument(
                protocol: $protocol,
                actor: $user,
                staged: $staged,
                documentRequirementId: isset($validated['document_requirement_id'])
                    ? (int) $validated['document_requirement_id']
                    : null,
                supersedesDocumentId: $supersedesId,
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->with('error', $e->getMessage());
        }

        $doc->load(['revision', 'requirement', 'reviewerRemarks']);

        $slotByReviewerId = $protocol->reviewerAssignments()
            ->pluck('blind_slot_number', 'reviewer_id')
            ->map(static fn ($slot): int => (int) ($slot ?: 1))
            ->all();

        $descriptor = $this->formatDocumentDescriptor($doc, $protocol, $user, $slotByReviewerId);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => "{$doc->original_filename} attached to protocol workspace.",
                'document' => $descriptor,
            ], 201);
        }

        return redirect()
            ->route('researcher.protocols.show', $protocol)
            ->with('success', "{$doc->original_filename} attached to protocol workspace.");
    }

    public function destroyDocument(Request $request, Protocol $protocol, ProtocolDocument $document): JsonResponse|RedirectResponse
    {
        abort_unless((int) $document->protocol_id === (int) $protocol->id, 404, 'Document does not belong to this protocol.');

        $document->loadMissing(['protocol', 'revision']);

        // ProtocolDocumentPolicy::delete enforces: owner + Draft revision + uploaded_by + zero reviewer remarks
        $this->authorize('delete', $document);

        $restoredDocumentId = null;

        try {
            DB::transaction(function () use ($protocol, $document, &$restoredDocumentId): void {
                $locked = ProtocolDocument::with('revision')
                    ->where('protocol_id', $protocol->id)
                    ->whereKey($document->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->revision?->status !== RevisionStatus::Draft) {
                    throw new InvalidArgumentException('Only unsubmitted draft documents in an open revision round may be removed.');
                }

                if ($locked->reviewerRemarks()->exists()) {
                    throw new InvalidArgumentException('Documents with reviewer remarks cannot be deleted.');
                }

                // If this draft replaced an earlier committed document, restore that earlier document as active
                if ($locked->supersedes_document_id !== null) {
                    $hasOtherSuccessor = ProtocolDocument::where('protocol_id', $protocol->id)
                        ->where('supersedes_document_id', $locked->supersedes_document_id)
                        ->whereKeyNot($locked->id)
                        ->exists();

                    if (! $hasOtherSuccessor) {
                        $previous = ProtocolDocument::where('protocol_id', $protocol->id)
                            ->whereKey($locked->supersedes_document_id)
                            ->lockForUpdate()
                            ->first();

                        if ($previous) {
                            $previous->forceFill(['is_current' => true])->save();
                            $restoredDocumentId = $previous->id;
                        }
                    }
                }

                $disk = $locked->disk;
                $storageKey = $locked->storage_key;

                $locked->forceFill(['is_current' => false])->save();
                $locked->delete();

                $this->storage->deleteAfterCommit($disk, $storageKey);
            });
        } catch (InvalidArgumentException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'deleted_id' => $document->id,
                'restored_document_id' => $restoredDocumentId,
                'message' => 'Draft document removed.',
            ]);
        }

        return redirect()
            ->route('researcher.protocols.show', $protocol)
            ->with('success', 'Draft document removed.');
    }

    public function submitRevision(SubmitRevisionRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        $this->authorize('submitRevision', $protocol);

        try {
            $updated = $this->workflow->submitRevisionRound(
                protocol: $protocol,
                researcherUser: $request->user(),
                researcherNotes: $request->validated('researcher_notes'),
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $redirectUrl = route('researcher.protocols.show', $updated);
        $message = $updated->status === ProtocolStatus::IncompleteResubmitted
            ? 'Intake corrections submitted and queued for Secretariat re-verification.'
            : "Revision Round #{$updated->current_revision_round} submitted for Secretariat pre-check.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'protocol_id' => $updated->id,
                'status' => $updated->status->value,
                'current_revision_round' => $updated->current_revision_round,
                'message' => $message,
                'redirect_url' => $redirectUrl,
            ]);
        }

        return redirect()
            ->to($redirectUrl)
            ->with('success', $message);
    }

    public function storeOr(StoreOrRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        $this->authorize('uploadOr', $protocol);

        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $stagedOr = null;

        try {
            if (! empty($validated['token'])) {
                $stagedOr = StagedUpload::where('token', $validated['token'])
                    ->where('user_id', $user->id)
                    ->where('status', 'completed')
                    ->first();

                if (! $stagedOr) {
                    throw new InvalidArgumentException('Uploaded Official Receipt session was not found or is incomplete.');
                }
            } elseif ($request->hasFile('or_file')) {
                $file = $request->file('or_file');
                $ext = strtolower($file->getClientOriginalExtension());
                $meta = $this->storage->validateLocalFile(
                    (string) $file->getRealPath(),
                    $ext,
                    ['pdf', 'jpg', 'jpeg', 'png', 'webp']
                );

                $disk = $this->storage->activeDisk();
                $token = (string) Str::uuid();
                $storageKey = $this->storage->generateStagedKey($user->id, $token, $meta['extension']);

                $stream = fopen((string) $file->getRealPath(), 'rb');
                if ($stream === false) {
                    throw new RuntimeException('Unable to read uploaded Official Receipt file.');
                }

                try {
                    Storage::disk($disk)->put($storageKey, $stream, [
                        'visibility' => 'private',
                        'ContentType' => $meta['mime_type'],
                    ]);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }

                $orReq = DocumentRequirement::where('slug', 'official-receipt')->first()
                    ?? DocumentRequirement::query()
                        ->orderBy('id')
                        ->get()
                        ->first(static function (DocumentRequirement $req): bool {
                            $slug = strtolower((string) ($req->slug ?? ''));
                            $name = strtolower((string) ($req->name ?? ''));

                            return str_contains($slug, 'official-receipt') || str_contains($name, 'official receipt');
                        });

                $stagedOr = StagedUpload::create([
                    'token' => $token,
                    'user_id' => $user->id,
                    'protocol_id' => $protocol->id,
                    'document_requirement_id' => $orReq?->id,
                    'slot_label' => $orReq?->name ?? 'Official Receipt (OR)',
                    'role_scope' => DocumentScope::OfficialReceipt,
                    'disk' => $disk,
                    'storage_key' => $storageKey,
                    'upload_mode' => 'direct',
                    'original_filename' => $this->storage->sanitizeOriginalFilename($file->getClientOriginalName(), $meta['extension']),
                    'mime_type' => $meta['mime_type'],
                    'extension' => $meta['extension'],
                    'size_bytes' => $meta['size_bytes'],
                    'total_chunks' => 1,
                    'uploaded_chunks' => [0],
                    'sha256' => $meta['sha256'],
                    'status' => 'completed',
                    'expires_at' => now()->addHours((int) config('reo.uploads.staged_ttl_hours', 24)),
                ]);
            }

            $updated = $this->workflow->submitOrUpdate(
                protocol: $protocol,
                researcherUser: $user,
                orNumber: (string) $validated['or_number'],
                stagedOr: $stagedOr,
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $message = "Official Receipt #{$updated->or_number} submitted for Secretariat verification.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'or_number' => $updated->or_number,
                'or_status' => $updated->or_status->value,
                'status' => $updated->status->value,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('researcher.protocols.show', $updated)
            ->with('success', $message);
    }

    public function correctCv(CorrectCvClassificationRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        $this->authorize('correctCv', $protocol);

        $validated = $request->validated();
        $category = ResearchCategory::where('is_active', true)
            ->findOrFail((int) $validated['research_category_id']);

        try {
            $updated = $this->workflow->correctCvClassification(
                protocol: $protocol,
                researcherUser: $request->user(),
                category: $category,
                adviserName: $validated['adviser_name'] ?? null,
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        $message = "Project classification updated to {$updated->project_type} ({$updated->category_name_snapshot}) and queued for Secretariat re-verification.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'project_type' => $updated->project_type,
                'research_category_id' => $updated->research_category_id,
                'category_name' => $updated->category_name_snapshot,
                'category_fee' => (float) $updated->category_fee_snapshot,
                'cv_status' => $updated->cv_status,
                'status' => $updated->status->value,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('researcher.protocols.show', $updated)
            ->with('success', $message);
    }

    /**
     * Format a ProtocolDocument into the exact JSON descriptor expected by `reoDocumentViewer` & `reoRevisionUploader`.
     *
     * @param  array<int, int>  $slotByReviewerId
     * @return array<string, mixed>
     */
    private function formatDocumentDescriptor(
        ProtocolDocument $doc,
        Protocol $protocol,
        User $user,
        array $slotByReviewerId,
    ): array {
        $isR2 = $this->storage->isR2Disk($doc->disk);
        $isWord = $doc->isWord();
        $serveUrl = route('documents.serve', $doc);
        $downloadUrl = route('documents.serve', ['document' => $doc->id, 'download' => 1]);

        $previewUrl = $serveUrl;
        $officeEmbedUrl = null;
        $previewMode = $doc->isPdf()
            ? 'pdf'
            : ($doc->isImage() ? 'image' : 'download_only');

        if ($isR2 && $isWord) {
            $presigned = $this->storage->createPresignedGetUrl($doc, false);
            if ($presigned !== null) {
                $previewUrl = $presigned;
                $officeEmbedUrl = 'https://view.officeapps.live.com/op/embed.aspx?src=' . urlencode($presigned);
                $previewMode = 'office_online';
            }
        }

        $canDelete = $user->can('delete', $doc);

        $anonymizedRemarks = $doc->reviewerRemarks
            ->map(static function (ReviewerDocumentRemark $remark) use ($slotByReviewerId): array {
                $slot = $slotByReviewerId[(int) $remark->reviewer_id] ?? 1;

                return [
                    'id' => $remark->id,
                    'blind_label' => "Reviewer {$slot}",
                    'blind_slot_number' => $slot,
                    'remarks' => $remark->remarks,
                    'action_required' => (bool) $remark->action_required,
                    'updated_at' => $remark->updated_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        return [
            'id' => $doc->id,
            'protocol_id' => $doc->protocol_id,
            'revision_id' => $doc->revision_id,
            'revision_round' => (int) ($doc->revision?->round_number ?? 0),
            'revision_status' => $doc->revision?->status?->value,
            'document_requirement_id' => $doc->document_requirement_id,
            'slot_label' => $doc->slot_label_snapshot,
            'role_scope' => $doc->role_scope->value,
            'role_scope_label' => $doc->role_scope->label(),
            'version' => (int) $doc->version,
            'supersedes_document_id' => $doc->supersedes_document_id,
            'is_current' => (bool) $doc->is_current,
            'original_filename' => $doc->original_filename,
            'extension' => strtolower($doc->extension),
            'mime_type' => $doc->mime_type,
            'size_bytes' => (int) $doc->size_bytes,
            'human_size' => $doc->human_size,
            'preview_url' => $previewUrl,
            'download_url' => $downloadUrl,
            'office_embed_url' => $officeEmbedUrl,
            'preview_mode' => $previewMode,
            'is_signed_public_url' => $isR2 && $isWord && $officeEmbedUrl !== null,
            'is_downloadable' => $user->can('download', $doc),
            'can_delete' => $canDelete,
            'delete_url' => $canDelete
                ? route('researcher.protocols.documents.destroy', ['protocol' => $protocol->id, 'document' => $doc->id])
                : null,
            'uploaded_at' => $doc->created_at?->toIso8601String(),
            'remarks' => $anonymizedRemarks,
        ];
    }
}
