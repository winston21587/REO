<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Secretariat\ApproveIntakeRequest;
use App\Http\Requests\Secretariat\FlagIncompleteRequest;
use App\Http\Requests\Secretariat\InvalidateCvRequest;
use App\Http\Requests\Secretariat\RejectOrRequest;
use App\Http\Requests\Secretariat\VerifyOrRequest;
use App\Models\DocumentRequirement;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Services\ProtocolStorageService;
use App\Services\ProtocolWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use InvalidArgumentException;
use RuntimeException;

class IntakeController extends Controller
{
    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
        private readonly ProtocolStorageService $storage,
    ) {}

    public function index(Request $request): View
    {
        $validTabs = ['pending_intake', 'incomplete_resubmitted', 'incomplete', 'flagged'];
        $selectedProtocolId = $request->filled('protocol') ? (int) $request->query('protocol') : null;
        $requestedTab = $request->query('tab');
        $activeTab = is_string($requestedTab) && in_array($requestedTab, $validTabs, true)
            ? $requestedTab
            : 'pending_intake';

        if (! $request->filled('tab') && $selectedProtocolId !== null) {
            $focusProtocol = Protocol::find($selectedProtocolId);
            if ($focusProtocol) {
                $activeTab = match ($focusProtocol->status) {
                    ProtocolStatus::IncompleteResubmitted => 'incomplete_resubmitted',
                    ProtocolStatus::Incomplete => ($focusProtocol->or_status === OrStatus::Rejected || $focusProtocol->cv_status === 'invalid')
                        ? 'flagged'
                        : 'incomplete',
                    default => 'pending_intake',
                };
            }
        }

        $search = trim((string) $request->query('search', ''));
        $terminalValues = [
            ProtocolStatus::Approved->value,
            ProtocolStatus::Disapproved->value,
            ProtocolStatus::Withdrawn->value,
        ];

        $tabCounts = [
            'pending_intake' => Protocol::where('status', ProtocolStatus::PendingIntake->value)->count(),
            'incomplete_resubmitted' => Protocol::where('status', ProtocolStatus::IncompleteResubmitted->value)->count(),
            'incomplete' => Protocol::where('status', ProtocolStatus::Incomplete->value)->count(),
            'flagged' => Protocol::whereNotIn('status', $terminalValues)
                ->where(function ($q): void {
                    $q->where('or_status', OrStatus::Rejected->value)
                        ->orWhere('cv_status', 'invalid');
                })
                ->count(),
        ];

        $query = Protocol::query()
            ->with([
                'researcher.user',
                'researcher.college',
                'researcher.department',
                'researcher.program',
                'researchCategory',
                'currentDocuments.requirement',
                'currentDocuments.revision',
                'feedbacks.author',
                'appointments',
            ]);

        if ($activeTab === 'flagged') {
            $query->whereNotIn('status', $terminalValues)
                ->where(function ($q): void {
                    $q->where('or_status', OrStatus::Rejected->value)
                        ->orWhere('cv_status', 'invalid');
                });
        } else {
            $query->where('status', $activeTab);
        }

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('protocol_code', 'like', $like)
                    ->orWhere('reoc_code', 'like', $like)
                    ->orWhere('study_title', 'like', $like)
                    ->orWhere('or_number', 'like', $like)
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

        $requirements = DocumentRequirement::active()->get();
        $orReq = $requirements->first(static function (DocumentRequirement $r): bool {
            $slug = strtolower((string) ($r->slug ?? ''));
            $name = strtolower((string) ($r->name ?? ''));

            return str_contains($slug, 'official-receipt') || str_contains($name, 'official receipt');
        });
        $orReqId = $orReq?->id ? (int) $orReq->id : null;

        $triageMap = [];
        foreach ($protocols->items() as $protocol) {
            $triageMap[$protocol->id] = $this->buildTriagePayload($protocol, $orReqId);
        }

        return view('secretariat.intake', [
            'protocols' => $protocols,
            'activeTab' => $activeTab,
            'tabCounts' => $tabCounts,
            'search' => $search,
            'selectedProtocolId' => $selectedProtocolId,
            'triageMap' => $triageMap,
            'requirements' => $requirements,
        ]);
    }

    public function approve(ApproveIntakeRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('triageIntake', $protocol);

        try {
            $appointmentDate = $request->filled('appointment_date')
                ? Carbon::parse((string) $request->validated('appointment_date'))
                : null;

            $updated = $this->workflow->approveIntakeForHardcopy(
                protocol: $protocol,
                secretariat: $request->user(),
                appointmentDate: $appointmentDate,
                notes: $request->validated('notes'),
            );

            return $this->actionSuccess(
                $request,
                "Intake verified for {$updated->display_code}. Protocol moved to Awaiting Hardcopy.",
                $updated
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->actionError($request, $e->getMessage());
        }
    }

    public function incomplete(FlagIncompleteRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('triageIntake', $protocol);

        try {
            $updated = $this->workflow->flagIncomplete(
                protocol: $protocol,
                secretariat: $request->user(),
                message: (string) $request->validated('message'),
                missingRequirementIds: (array) $request->validated('missing_requirement_ids', []),
            );

            return $this->actionSuccess(
                $request,
                "Protocol {$updated->display_code} flagged as Incomplete and researcher notified.",
                $updated
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->actionError($request, $e->getMessage());
        }
    }

    public function verifyOr(VerifyOrRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('verifyOr', $protocol);

        try {
            $updated = $this->workflow->verifyOr(
                protocol: $protocol,
                secretariat: $request->user(),
                orNumber: $request->validated('or_number'),
            );

            return $this->actionSuccess(
                $request,
                "Official Receipt verified for {$updated->display_code}.",
                $updated
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->actionError($request, $e->getMessage());
        }
    }

    public function rejectOr(RejectOrRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('verifyOr', $protocol);

        try {
            $updated = $this->workflow->rejectOr(
                protocol: $protocol,
                secretariat: $request->user(),
                remarks: (string) $request->validated('remarks'),
            );

            return $this->actionSuccess(
                $request,
                "Official Receipt rejected for {$updated->display_code}. Researcher can re-upload without deadlock.",
                $updated
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->actionError($request, $e->getMessage());
        }
    }

    public function verifyCv(Request $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('verifyCv', $protocol);

        try {
            $updated = $this->workflow->verifyCv($protocol, $request->user());

            return $this->actionSuccess(
                $request,
                "Principal Investigator CV classification verified for {$updated->display_code}.",
                $updated
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->actionError($request, $e->getMessage());
        }
    }

    public function invalidateCv(InvalidateCvRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('verifyCv', $protocol);

        try {
            $updated = $this->workflow->invalidateCv(
                protocol: $protocol,
                secretariat: $request->user(),
                remarks: (string) $request->validated('remarks'),
            );

            return $this->actionSuccess(
                $request,
                "CV classification flagged invalid for {$updated->display_code}. Researcher notified to update classification.",
                $updated
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->actionError($request, $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTriagePayload(Protocol $protocol, ?int $orReqId = null): array
    {
        if ($orReqId === null) {
            $orReq = DocumentRequirement::where('slug', 'official-receipt')->first()
                ?? DocumentRequirement::query()
                    ->orderBy('id')
                    ->get()
                    ->first(static function (DocumentRequirement $r): bool {
                        $slug = strtolower((string) ($r->slug ?? ''));
                        $name = strtolower((string) ($r->name ?? ''));

                        return str_contains($slug, 'official-receipt') || str_contains($name, 'official receipt');
                    });
            $orReqId = $orReq?->id ? (int) $orReq->id : null;
        }

        // Always resolve the latest active OR document by version DESC, id DESC so newly uploaded OR images win immediately.
        $orDoc = $protocol->documents()
            ->with(['requirement', 'revision'])
            ->where('is_current', true)
            ->where(function ($q) use ($orReqId): void {
                $q->where('role_scope', DocumentScope::OfficialReceipt->value);
                if ($orReqId !== null) {
                    $q->orWhere('document_requirement_id', $orReqId);
                }
            })
            ->orderByDesc('version')
            ->orderByDesc('id')
            ->first();

        $docs = $protocol->currentDocuments
            ->sort(static function (ProtocolDocument $a, ProtocolDocument $b): int {
                $orderCmp = ($a->requirement?->sort_order ?? 999) <=> ($b->requirement?->sort_order ?? 999);
                if ($orderCmp !== 0) {
                    return $orderCmp;
                }

                return ($b->version <=> $a->version) ?: ($b->id <=> $a->id);
            })
            ->filter(static function (ProtocolDocument $d) use ($orDoc, $orReqId): bool {
                $isOr = $d->role_scope === DocumentScope::OfficialReceipt
                    || ($orReqId !== null && (int) $d->document_requirement_id === $orReqId);

                return ! $isOr || ($orDoc !== null && (int) $d->id === (int) $orDoc->id);
            })
            ->values();

        if ($orDoc !== null && ! $docs->contains(static fn (ProtocolDocument $d): bool => (int) $d->id === (int) $orDoc->id)) {
            $docs->push($orDoc);
        }

        $cvDoc = $docs
            ->filter(static fn (ProtocolDocument $d): bool => $d->requirement?->slug === 'curriculum-vitae'
                || (bool) preg_match('/\b(curriculum vitae|cv)\b/i', (string) $d->slot_label_snapshot))
            ->sort(static fn (ProtocolDocument $a, ProtocolDocument $b): int => ($b->version <=> $a->version) ?: ($b->id <=> $a->id))
            ->first();

        $presentRequirementIds = $docs->pluck('document_requirement_id')
            ->filter()
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($orDoc !== null && $orReqId !== null && ! $presentRequirementIds->contains($orReqId)) {
            $presentRequirementIds->push($orReqId);
        }

        $fee = (float) $protocol->category_fee_snapshot;
        $orReady = $protocol->or_status === OrStatus::Verified;
        $cvReady = in_array($protocol->cv_status, ['valid', 'verified'], true);

        return [
            'id' => $protocol->id,
            'display_code' => $protocol->display_code,
            'study_title' => $protocol->study_title,
            'status' => $protocol->status->value,
            'status_label' => $protocol->status->label(),
            'status_tone' => $protocol->status->tone(),
            'project_type' => $protocol->project_type,
            'category_name' => $protocol->category_name_snapshot,
            'category_fee' => $fee,
            'research_type' => $protocol->research_type,
            'adviser_name' => $protocol->adviser_name,
            'or_number' => $protocol->or_number,
            'or_status' => $protocol->or_status->value,
            'or_status_label' => $protocol->or_status->label(),
            'or_rejection_remarks' => $protocol->or_rejection_remarks,
            'cv_status' => $protocol->cv_status,
            'cv_remarks' => $protocol->cv_remarks,
            'can_approve_intake' => $orReady && $cvReady,
            'submitted_at' => $protocol->created_at?->toIso8601String(),
            'submitted_human' => $protocol->created_at?->format('M j, Y g:i A'),
            'researcher' => [
                'name' => $protocol->researcher?->user?->full_name ?? 'Unknown Researcher',
                'email' => $protocol->researcher?->user?->email,
                'affiliation_type' => $protocol->researcher?->affiliation_type ?? 'internal',
                'college' => $protocol->researcher?->resolved_college_name,
                'department' => $protocol->researcher?->resolved_department_name,
                'program' => $protocol->researcher?->resolved_program_name,
                'contact_number' => $protocol->researcher?->contact_number,
            ],
            'or_document' => $orDoc ? $this->formatDocumentForViewer($orDoc) : null,
            'cv_document' => $cvDoc ? $this->formatDocumentForViewer($cvDoc) : null,
            'documents' => $docs->map(fn (ProtocolDocument $d) => $this->formatDocumentForViewer($d))->all(),
            'present_requirement_ids' => $presentRequirementIds->values()->all(),
            'feedbacks' => $protocol->feedbacks->take(5)->map(static fn ($f): array => [
                'id' => $f->id,
                'category' => $f->category,
                'author' => $f->author?->full_name ?? 'Committee',
                'message' => $f->message,
                'created_at' => $f->created_at?->format('M j, Y g:i A'),
            ])->values()->all(),
            'routes' => [
                'approve' => route('secretariat.intake.approve', $protocol),
                'incomplete' => route('secretariat.intake.incomplete', $protocol),
                'verify_or' => route('secretariat.or.verify', $protocol),
                'reject_or' => route('secretariat.or.reject', $protocol),
                'verify_cv' => route('secretariat.cv.verify', $protocol),
                'invalidate_cv' => route('secretariat.cv.invalidate', $protocol),
                'workspace' => route('secretariat.protocols.show', $protocol),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDocumentForViewer(ProtocolDocument $doc): array
    {
        $baseServeUrl = Route::has('documents.serve')
            ? route('documents.serve', $doc)
            : url("/documents/{$doc->id}/serve");

        $ext = ltrim(strtolower((string) ($doc->extension ?: pathinfo((string) $doc->original_filename, PATHINFO_EXTENSION))), '.');
        $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
        $isPdf = $ext === 'pdf';
        $isDocx = in_array($ext, ['doc', 'docx'], true);

        $isR2 = $this->storage->isR2Disk($doc->disk);
        $officeEmbedUrl = null;
        $previewMode = $isImage ? 'image' : ($isPdf ? 'pdf' : 'download_only');
        $isSignedPublicUrl = false;

        if ($isDocx) {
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
            'original_filename' => $doc->original_filename,
            'extension' => $ext,
            'mime_type' => (string) ($doc->mime_type ?? ''),
            'is_image' => $isImage,
            'is_pdf' => $isPdf,
            'is_docx' => $isDocx,
            'size_bytes' => (int) $doc->size_bytes,
            'human_size' => $doc->human_size,
            'version' => (int) $doc->version,
            'revision_round' => $doc->revision?->round_number ?? 0,
            'is_current' => (bool) $doc->is_current,
            'preview_url' => $baseServeUrl,
            'download_url' => $baseServeUrl . '?download=1',
            'office_embed_url' => $officeEmbedUrl,
            'preview_mode' => $previewMode,
            'is_signed_public_url' => $isSignedPublicUrl,
            'is_downloadable' => true,
            'uploaded_at' => $doc->created_at?->toIso8601String(),
        ];
    }

    private function actionSuccess(Request $request, string $message, Protocol $protocol): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'protocol' => [
                    'id' => $protocol->id,
                    'status' => $protocol->status->value,
                    'status_label' => $protocol->status->label(),
                    'or_status' => $protocol->or_status->value,
                    'or_status_label' => $protocol->or_status->label(),
                    'or_number' => $protocol->or_number,
                    'cv_status' => $protocol->cv_status,
                    'can_approve_intake' => $protocol->or_status === OrStatus::Verified
                        && in_array($protocol->cv_status, ['valid', 'verified'], true),
                ],
            ]);
        }

        return back()->with('success', $message);
    }

    private function actionError(Request $request, string $message): JsonResponse|RedirectResponse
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
