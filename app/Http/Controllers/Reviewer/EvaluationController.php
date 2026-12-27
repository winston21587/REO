<?php

namespace App\Http\Controllers\Reviewer;

use App\Enums\DocumentScope;
use App\Enums\ProtocolStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reviewer\AttachEvaluationRequest;
use App\Http\Requests\Reviewer\CompleteEvaluationRequest;
use App\Http\Requests\Reviewer\SaveDocumentRemarkRequest;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\StagedUpload;
use App\Models\User;
use App\Services\ProtocolStorageService;
use App\Services\ProtocolWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class EvaluationController extends Controller
{
    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
        private readonly ProtocolStorageService $storage,
    ) {}

    public function show(Request $request, Protocol $protocol): View
    {
        Gate::authorize('view', $protocol);

        $user = $request->user()->loadMissing('reviewer');

        $assignment = $protocol->reviewerAssignments()
            ->where('reviewer_id', $user->id)
            ->firstOrFail();

        $canViewIdentity = Gate::allows('viewResearcherIdentity', $protocol);

        // Load protocol relations — STRICTLY omit researcher PII when Blind Evaluation is active
        $eagerRelations = [
            'researchCategory',
            'revisions',
            'documents.requirement',
            'documents.revision',
            'documents.reviewerRemarks' => static fn ($q) => $q->where('reviewer_id', $user->id),
        ];

        if ($canViewIdentity) {
            $eagerRelations[] = 'researcher.user';
            $eagerRelations[] = 'researcher.college';
            $eagerRelations[] = 'researcher.department';
            $eagerRelations[] = 'researcher.program';
        }

        $protocol->load($eagerRelations);

        $researcherProfile = null;
        if ($canViewIdentity && $protocol->researcher) {
            $researcherProfile = [
                'name' => $protocol->researcher->user?->full_name,
                'email' => $protocol->researcher->user?->email,
                'affiliation_type' => $protocol->researcher->affiliation_type,
                'college' => $protocol->researcher->resolved_college_name,
                'department' => $protocol->researcher->resolved_department_name,
                'program' => $protocol->researcher->resolved_program_name,
            ];
        }

        // Enforce ProtocolDocumentPolicy::view strictly on EVERY document (never leak OR / CV / peer evaluations!)
        $authorizedDocs = $protocol->documents
            ->filter(static fn (ProtocolDocument $doc): bool => Gate::forUser($user)->allows('view', $doc))
            ->values();

        $myEvaluationDocuments = $authorizedDocs
            ->filter(static fn (ProtocolDocument $doc): bool => $doc->role_scope === DocumentScope::ReviewerEvaluation
                && $doc->uploaded_by === $user->id)
            ->sortByDesc('id')
            ->map(fn (ProtocolDocument $doc): array => $this->formatDocumentForViewer($doc, $user))
            ->values()
            ->all();

        $dossierDocuments = $authorizedDocs
            ->reject(static fn (ProtocolDocument $doc): bool => $doc->role_scope === DocumentScope::ReviewerEvaluation)
            ->sortBy([
                static fn (ProtocolDocument $a, ProtocolDocument $b): int => ($b->is_current ? 1 : 0) <=> ($a->is_current ? 1 : 0),
                static fn (ProtocolDocument $a, ProtocolDocument $b): int => ($b->revision?->round_number ?? 0) <=> ($a->revision?->round_number ?? 0),
                static fn (ProtocolDocument $a, ProtocolDocument $b): int => ($a->requirement?->sort_order ?? 999) <=> ($b->requirement?->sort_order ?? 999),
                static fn (ProtocolDocument $a, ProtocolDocument $b): int => $b->id <=> $a->id,
            ])
            ->values();

        $viewerDocuments = $dossierDocuments
            ->map(fn (ProtocolDocument $doc): array => $this->formatDocumentForViewer($doc, $user))
            ->values()
            ->all();

        $myRemarksByDocument = [];
        foreach ($dossierDocuments as $doc) {
            $ownRemark = $doc->reviewerRemarks->firstWhere('reviewer_id', $user->id);
            if ($ownRemark) {
                $myRemarksByDocument[$doc->id] = [
                    'id' => $ownRemark->id,
                    'remarks' => $ownRemark->remarks,
                    'action_required' => $ownRemark->action_required,
                    'updated_at' => $ownRemark->updated_at?->toIso8601String(),
                ];
            }
        }

        $isReviewableStatus = in_array($protocol->status, [
            ProtocolStatus::UnderReview,
            ProtocolStatus::ReviewingRevisions,
        ], true);

        $isLocked = $assignment->isCompleted() || ! $isReviewableStatus;

        $evaluationUploadConfig = [
            'init_url' => Route::has('api.uploads.init') ? route('api.uploads.init') : url('/api/uploads/init'),
            'attach_url' => route('reviewer.protocols.attach_evaluation', $protocol),
            'role_scope' => DocumentScope::ReviewerEvaluation->value,
            'max_file_size_mb' => (int) config('reo.uploads.max_file_size_mb', 25),
            'allowed_extensions' => ['pdf', 'doc', 'docx'],
        ];

        return view('reviewer.protocol_workspace', [
            'protocol' => $protocol,
            'assignment' => $assignment,
            'isBlind' => ! $canViewIdentity,
            'researcherProfile' => $researcherProfile,
            'isLocked' => $isLocked,
            'viewerDocuments' => $viewerDocuments,
            'initialDocumentId' => $viewerDocuments[0]['id'] ?? null,
            'myEvaluationDocuments' => $myEvaluationDocuments,
            'myRemarksByDocument' => $myRemarksByDocument,
            'evaluationUploadConfig' => $evaluationUploadConfig,
            'decisionOptions' => [
                ['value' => 'approved', 'label' => 'Approve (No Revisions Required)'],
                ['value' => 'minor_modifications', 'label' => 'Minor Modifications Required'],
                ['value' => 'major_modifications', 'label' => 'Major Modifications Required'],
                ['value' => 'disapproved', 'label' => 'Disapprove'],
            ],
        ]);
    }

    public function saveRemark(
        SaveDocumentRemarkRequest $request,
        Protocol $protocol,
        ProtocolDocument $document,
    ): JsonResponse|RedirectResponse {
        abort_unless($document->protocol_id === $protocol->id, 404);

        Gate::authorize('evaluate', $protocol);
        Gate::authorize('view', $document);

        try {
            $remark = $this->workflow->saveDocumentRemark(
                document: $document,
                reviewer: $request->user(),
                remarks: (string) $request->validated('remarks'),
                actionRequired: $request->boolean('action_required'),
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'saved' => true,
                    'remark' => [
                        'id' => $remark->id,
                        'protocol_document_id' => $remark->protocol_document_id,
                        'remarks' => $remark->remarks,
                        'action_required' => $remark->action_required,
                        'updated_at' => $remark->updated_at?->toIso8601String(),
                    ],
                ]);
            }

            return back()->with('success', 'Document remark saved.');
        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function attachEvaluation(AttachEvaluationRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('evaluate', $protocol);

        $user = $request->user();
        $staged = StagedUpload::query()
            ->where('token', (string) $request->validated('token'))
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->first();

        if (! $staged) {
            $msg = 'Uploaded evaluation file was not found or is incomplete. Please upload again.';
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $msg], 422);
            }

            return back()->with('error', $msg);
        }

        if ($request->filled('slot_label')) {
            $staged->forceFill(['slot_label' => trim((string) $request->validated('slot_label'))])->save();
        }

        try {
            $document = $this->workflow->attachStagedDocument(
                protocol: $protocol,
                actor: $user,
                staged: $staged,
                documentRequirementId: null,
                supersedesDocumentId: null,
                scopeOverride: DocumentScope::ReviewerEvaluation,
            );

            $formatted = $this->formatDocumentForViewer($document->loadMissing(['requirement', 'revision']), $user);
            $message = 'Confidential reviewer evaluation sheet attached.';

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'attached' => true,
                    'message' => $message,
                    'document' => $formatted,
                ], 201);
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function deleteEvaluation(
        Request $request,
        Protocol $protocol,
        ProtocolDocument $document,
    ): JsonResponse|RedirectResponse {
        abort_unless(
            $document->protocol_id === $protocol->id
            && $document->role_scope === DocumentScope::ReviewerEvaluation,
            404
        );

        Gate::authorize('evaluate', $protocol);
        Gate::authorize('delete', $document);

        DB::transaction(function () use ($document): void {
            $disk = $document->disk;
            $key = $document->storage_key;
            $document->delete();
            $this->storage->deleteAfterCommit($disk, $key);
        });

        $message = 'Confidential evaluation sheet removed.';

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function complete(CompleteEvaluationRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('evaluate', $protocol);

        try {
            $updated = $this->workflow->completeReviewerEvaluation(
                protocol: $protocol,
                reviewer: $request->user(),
                decision: $request->normalizedDecision(),
                summaryRemarks: $request->formattedSummaryRemarks(),
            );

            $message = $updated->status === ProtocolStatus::ReadyForChairDecision
                ? "Evaluation submitted and locked. All reviewers have finished — {$updated->display_code} advanced to the Committee Chair."
                : "Evaluation submitted and locked for {$updated->display_code}. Waiting for remaining assigned reviewer(s).";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'protocol_status' => $updated->status->value,
                    'redirect_url' => route('reviewer.dashboard'),
                ]);
            }

            return redirect()->route('reviewer.dashboard')->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDocumentForViewer(ProtocolDocument $doc, User $viewer): array
    {
        $baseServeUrl = Route::has('documents.serve')
            ? route('documents.serve', $doc)
            : url("/documents/{$doc->id}/serve");

        $canDownload = Gate::forUser($viewer)->allows('download', $doc);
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

        $ownRemark = $doc->relationLoaded('reviewerRemarks')
            ? $doc->reviewerRemarks->firstWhere('reviewer_id', $viewer->id)
            : null;

        return [
            'id' => $doc->id,
            'document_requirement_id' => $doc->document_requirement_id,
            'slot_label' => $doc->slot_label_snapshot,
            'role_scope' => $doc->role_scope->value,
            'original_filename' => $doc->original_filename,
            'extension' => strtolower((string) $doc->extension),
            'size_bytes' => $doc->size_bytes,
            'human_size' => $doc->human_size,
            'version' => $doc->version,
            'revision_round' => $doc->revision?->round_number ?? 0,
            'is_current' => $doc->is_current,
            'preview_url' => $baseServeUrl,
            'download_url' => $canDownload ? ($baseServeUrl . '?download=1') : null,
            'office_embed_url' => $officeEmbedUrl,
            'preview_mode' => $previewMode,
            'is_signed_public_url' => $isSignedPublicUrl,
            'is_downloadable' => $canDownload,
            'uploaded_at' => $doc->created_at?->toIso8601String(),
            'my_remark' => $ownRemark ? [
                'id' => $ownRemark->id,
                'remarks' => $ownRemark->remarks,
                'action_required' => $ownRemark->action_required,
                'updated_at' => $ownRemark->updated_at?->toIso8601String(),
            ] : null,
        ];
    }
}
