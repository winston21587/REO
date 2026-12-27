<?php

namespace App\Services;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Enums\RevisionStatus;
use App\Enums\UserRole;
use App\Models\Appointment;
use App\Models\DocumentRequirement;
use App\Models\Protocol;
use App\Models\ProtocolAuditLog;
use App\Models\ProtocolDocument;
use App\Models\ProtocolFeedback;
use App\Models\ProtocolReviewerAssignment;
use App\Models\ProtocolRevision;
use App\Models\ResearchCategory;
use App\Models\Researcher;
use App\Models\ReviewerDocumentRemark;
use App\Models\StagedUpload;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ProtocolWorkflowService
{
    public function __construct(
        private readonly ProtocolStorageService $storage,
        private readonly NotificationDispatcher $notifications,
    ) {}

    /**
     * Atomically create a new protocol submission from completed StagedUploads with idempotency support.
     *
     * @param  array{
     *     study_title: string,
     *     research_category_id: int,
     *     research_type?: ?string,
     *     adviser_name?: ?string,
     *     or_number?: ?string
     * }  $data
     * @param  list<array{token: string, document_requirement_id?: ?int, role_scope?: ?string}>  $stagedEntries
     */
    public function submitInitialProtocol(
        Researcher $researcher,
        array $data,
        array $stagedEntries,
        ?string $idempotencyKey = null,
    ): Protocol {
        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = Protocol::withTrashed()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ($existing->researcher_id !== $researcher->id || $existing->trashed()) {
                    throw new InvalidArgumentException('Idempotency key has already been used. Please retry with a new submission key.');
                }

                return $existing;
            }
        }

        return DB::transaction(function () use ($researcher, $data, $stagedEntries, $idempotencyKey): Protocol {
            $category = ResearchCategory::where('is_active', true)->findOrFail((int) $data['research_category_id']);

            $maxFiles = (int) config('reo.uploads.max_files_per_submission', 20);
            $maxTotalBytes = (int) config('reo.uploads.max_total_size_bytes', 150 * 1024 * 1024);

            if (count($stagedEntries) > $maxFiles) {
                throw new InvalidArgumentException("Cannot attach more than {$maxFiles} files per submission.");
            }

            $tokens = collect($stagedEntries)->pluck('token')->filter()->unique()->values()->all();
            $stagedMap = StagedUpload::where('user_id', $researcher->user_id)
                ->whereIn('token', $tokens)
                ->where('status', 'completed')
                ->lockForUpdate()
                ->get()
                ->keyBy('token');

            if ($stagedMap->count() !== count($tokens)) {
                throw new InvalidArgumentException('One or more uploaded files are incomplete, expired, or invalid. Please re-upload missing files.');
            }

            $totalBytes = (int) $stagedMap->sum('size_bytes');
            if ($totalBytes > $maxTotalBytes) {
                $maxMb = (int) config('reo.uploads.max_total_size_mb', 150);
                throw new InvalidArgumentException("Total attached file size exceeds {$maxMb} MB.");
            }

            // Enforce mandatory DocumentRequirements
            $attachedReqIds = collect($stagedEntries)
                ->map(fn ($e) => $e['document_requirement_id'] ?? $stagedMap->get($e['token'])?->document_requirement_id)
                ->filter()
                ->map(static fn ($id) => (int) $id)
                ->unique()
                ->all();

            $missingMandatory = DocumentRequirement::active()
                ->where('is_mandatory', true)
                ->whereNotIn('id', $attachedReqIds)
                ->pluck('name')
                ->all();

            if (! empty($missingMandatory)) {
                throw new InvalidArgumentException('Missing mandatory documents: ' . implode(', ', $missingMandatory) . '.');
            }

            $orNumber = trim((string) ($data['or_number'] ?? '')) ?: null;
            $hasOrDoc = collect($stagedEntries)->contains(function ($entry) use ($stagedMap): bool {
                $staged = $stagedMap->get($entry['token']);
                if (! $staged) {
                    return false;
                }

                $entryReqId = $entry['document_requirement_id'] ?? $staged->document_requirement_id;
                $entryReq = $entryReqId ? DocumentRequirement::find($entryReqId) : $staged->requirement;

                return $staged->role_scope === DocumentScope::OfficialReceipt
                    || $this->isOfficialReceiptRequirement($entryReq);
            });

            $orStatus = ($orNumber !== null || $hasOrDoc)
                ? OrStatus::Pending
                : ((float) $category->fee <= 0.0 ? OrStatus::Verified : OrStatus::Unsubmitted);

            $protocol = Protocol::create([
                'researcher_id' => $researcher->id,
                'research_category_id' => $category->id,
                'project_type' => $category->classification,
                'category_name_snapshot' => $category->name,
                'category_fee_snapshot' => $category->fee,
                'research_type' => $data['research_type'] ?? null,
                'study_title' => trim($data['study_title']),
                'adviser_name' => $category->classification === 'Course Requirement'
                    ? (trim((string) ($data['adviser_name'] ?? '')) ?: null)
                    : null,
                'status' => ProtocolStatus::PendingIntake,
                'review_type' => ReviewType::Unassigned,
                'or_number' => $orNumber,
                'or_status' => $orStatus,
                'cv_status' => 'pending',
                'current_revision_round' => 0,
                'idempotency_key' => $idempotencyKey ?: null,
            ]);

            $protocol->forceFill([
                'protocol_code' => sprintf('%s-%s-%04d', config('reo.certificate.code_prefix', 'REO'), now()->format('Y'), $protocol->id),
            ])->save();

            $initialRevision = ProtocolRevision::create([
                'protocol_id' => $protocol->id,
                'round_number' => 0,
                'status' => RevisionStatus::Submitted,
                'submitted_at' => now(),
            ]);

            foreach ($stagedEntries as $entry) {
                $staged = $stagedMap->get($entry['token']);
                $reqId = $entry['document_requirement_id'] ?? $staged->document_requirement_id;
                $requirement = $reqId ? DocumentRequirement::find($reqId) : null;

                $scope = DocumentScope::tryFrom((string) ($entry['role_scope'] ?? ''))
                    ?? ($this->isOfficialReceiptRequirement($requirement)
                        ? DocumentScope::OfficialReceipt
                        : $staged->role_scope);

                if ($scope === DocumentScope::OfficialReceipt && ! $this->isOfficialReceiptRequirement($requirement)) {
                    $requirement = $this->findOfficialReceiptRequirement() ?? $requirement;
                }

                $moved = $this->storage->promoteStagedUpload($staged, $protocol->id);

                ProtocolDocument::create([
                    'protocol_id' => $protocol->id,
                    'revision_id' => $initialRevision->id,
                    'document_requirement_id' => $requirement?->id,
                    'slot_label_snapshot' => $requirement?->name ?? $staged->slot_label,
                    'role_scope' => $scope,
                    'version' => 1,
                    'supersedes_document_id' => null,
                    'is_current' => true,
                    'disk' => $moved['disk'],
                    'storage_key' => $moved['storage_key'],
                    'original_filename' => $staged->original_filename,
                    'mime_type' => $staged->mime_type,
                    'extension' => $staged->extension,
                    'size_bytes' => $staged->size_bytes,
                    'sha256' => $staged->sha256,
                    'uploaded_by' => $researcher->user_id,
                    'is_visible_to_researcher' => ! $scope->isConfidentialFromResearcher(),
                ]);

                $staged->forceFill([
                    'protocol_id' => $protocol->id,
                    'status' => 'committed',
                ])->save();
            }

            $this->recordAudit(
                protocol: $protocol,
                actor: $researcher->user,
                action: 'Protocol Submitted',
                from: null,
                to: ProtocolStatus::PendingIntake,
                description: "Initial protocol submission created ({$protocol->protocol_code}) with " . count($stagedEntries) . ' attached document(s).',
            );

            $this->notifications->notifyResearcher(
                protocol: $protocol,
                title: 'Protocol Submitted for Intake Screening',
                message: "Your research protocol \"{$protocol->study_title}\" ({$protocol->protocol_code}) has been received and queued for REO Secretariat intake verification.",
                type: 'success',
            );

            $this->notifications->notifyRole(
                role: UserRole::Admin,
                title: 'New Protocol Pending Intake',
                message: "New protocol {$protocol->protocol_code} (\"{$protocol->study_title}\") has been submitted and requires intake triage, OR verification, and CV review.",
                type: 'info',
                protocol: $protocol,
                actionUrl: "/secretariat/intake?protocol={$protocol->id}",
            );

            return $protocol->fresh(['revisions', 'currentDocuments', 'researcher.user']);
        });
    }

    /**
     * Attach or replace a document via completed StagedUpload WITHOUT deleting rows with remarks.
     */
    public function attachStagedDocument(
        Protocol $protocol,
        User $actor,
        StagedUpload $staged,
        ?int $documentRequirementId = null,
        ?int $supersedesDocumentId = null,
        ?DocumentScope $scopeOverride = null,
    ): ProtocolDocument {
        if ($staged->user_id !== $actor->id || $staged->status !== 'completed') {
            throw new InvalidArgumentException('Staged upload is not owned by the user or is not completed.');
        }

        return DB::transaction(function () use (
            $protocol,
            $actor,
            $staged,
            $documentRequirementId,
            $supersedesDocumentId,
            $scopeOverride
        ): ProtocolDocument {
            $lockedProtocol = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            $reqId = $documentRequirementId ?? $staged->document_requirement_id;
            $requirement = $reqId ? DocumentRequirement::find($reqId) : null;

            $explicitSuperseded = null;
            if ($supersedesDocumentId !== null) {
                $explicitSuperseded = ProtocolDocument::with('requirement')
                    ->where('protocol_id', $lockedProtocol->id)
                    ->whereKey($supersedesDocumentId)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $isReviewerUpload = $scopeOverride === DocumentScope::ReviewerEvaluation
                || ($scopeOverride === null && $actor->isReviewer());

            $isOrSlot = ! $isReviewerUpload && (
                $scopeOverride === DocumentScope::OfficialReceipt
                || $staged->role_scope === DocumentScope::OfficialReceipt
                || $this->isOfficialReceiptRequirement($requirement)
                || ($explicitSuperseded !== null && (
                    $explicitSuperseded->role_scope === DocumentScope::OfficialReceipt
                    || $this->isOfficialReceiptRequirement($explicitSuperseded->requirement)
                ))
            );

            if ($isOrSlot) {
                $scope = DocumentScope::OfficialReceipt;
                $orRequirement = $this->isOfficialReceiptRequirement($requirement)
                    ? $requirement
                    : $this->findOfficialReceiptRequirement();
                if ($orRequirement !== null) {
                    $requirement = $orRequirement;
                }
            } else {
                $scope = $scopeOverride
                    ?? ($isReviewerUpload
                        ? DocumentScope::ReviewerEvaluation
                        : DocumentScope::ResearcherSubmission);
            }

            $revision = $this->resolveTargetRevisionForUpload($lockedProtocol, $actor, $scope);

            $superseded = $explicitSuperseded;
            $version = 1;

            if ($isOrSlot) {
                $orRequirementId = $requirement?->id;

                $priorOrDocs = $this->officialReceiptDocumentsQuery($lockedProtocol->id, $orRequirementId)
                    ->where('is_current', true)
                    ->orderByDesc('version')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                $maxOrVersion = (int) $this->officialReceiptDocumentsQuery($lockedProtocol->id, $orRequirementId)
                    ->max('version');

                foreach ($priorOrDocs as $oldOrDoc) {
                    $oldOrDoc->forceFill(['is_current' => false])->save();
                }

                if ($explicitSuperseded !== null && $explicitSuperseded->is_current) {
                    $explicitSuperseded->forceFill(['is_current' => false])->save();
                }

                $superseded = $priorOrDocs->first() ?? $explicitSuperseded;
                $version = max($maxOrVersion, (int) ($superseded?->version ?? 0)) + 1;
            } else {
                if ($superseded === null && $requirement && ! $requirement->is_multiple && $scope !== DocumentScope::ReviewerEvaluation) {
                    $priorSlotDocs = ProtocolDocument::where('protocol_id', $lockedProtocol->id)
                        ->where('document_requirement_id', $requirement->id)
                        ->where('is_current', true)
                        ->orderByDesc('version')
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->get();

                    foreach ($priorSlotDocs as $oldSlotDoc) {
                        $oldSlotDoc->forceFill(['is_current' => false])->save();
                    }

                    $superseded = $priorSlotDocs->first();
                } elseif ($superseded !== null && $superseded->is_current) {
                    // Immutable versioning: mark old row non-current, preserving all reviewer remarks!
                    $superseded->forceFill(['is_current' => false])->save();
                }

                if ($superseded !== null) {
                    $version = $superseded->version + 1;
                }
            }

            $moved = $this->storage->promoteStagedUpload($staged, $lockedProtocol->id);

            $doc = ProtocolDocument::create([
                'protocol_id' => $lockedProtocol->id,
                'revision_id' => $revision->id,
                'document_requirement_id' => $requirement?->id ?? $superseded?->document_requirement_id,
                'slot_label_snapshot' => $requirement?->name ?? $superseded?->slot_label_snapshot ?? $staged->slot_label ?? ($isOrSlot ? 'Official Receipt (OR)' : null),
                'role_scope' => $scope,
                'version' => $version,
                'supersedes_document_id' => $superseded?->id,
                'is_current' => true,
                'disk' => $moved['disk'],
                'storage_key' => $moved['storage_key'],
                'original_filename' => $staged->original_filename,
                'mime_type' => $staged->mime_type,
                'extension' => $staged->extension,
                'size_bytes' => $staged->size_bytes,
                'sha256' => $staged->sha256,
                'uploaded_by' => $actor->id,
                'is_visible_to_researcher' => ! $scope->isConfidentialFromResearcher(),
            ]);

            $staged->forceFill([
                'protocol_id' => $lockedProtocol->id,
                'status' => 'committed',
            ])->save();

            if ($isOrSlot) {
                $lockedProtocol->forceFill([
                    'or_status' => OrStatus::Pending,
                    'or_rejection_remarks' => null,
                    'or_verified_by' => null,
                    'or_verified_at' => null,
                ])->save();
            }

            $this->recordAudit(
                protocol: $lockedProtocol,
                actor: $actor,
                action: $superseded ? 'Document Replaced (New Version)' : 'Document Attached',
                from: $lockedProtocol->status,
                to: $lockedProtocol->status,
                description: "Uploaded {$doc->slot_label_snapshot} v{$doc->version} ({$doc->original_filename}).",
                metadata: [
                    'document_id' => $doc->id,
                    'supersedes_document_id' => $superseded?->id,
                    'role_scope' => $scope->value,
                ],
            );

            return $doc;
        });
    }

    /**
     * Researcher submits either an Intake Correction (Incomplete -> IncompleteResubmitted)
     * or a Delta Revision Round (WaitingForRevision -> RevisionSubmitted for Secretariat pre-check).
     */
    public function submitRevisionRound(Protocol $protocol, User $researcherUser, ?string $researcherNotes = null): Protocol
    {
        return DB::transaction(function () use ($protocol, $researcherUser, $researcherNotes): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === ProtocolStatus::Incomplete) {
                $this->assertTransition($locked, ProtocolStatus::IncompleteResubmitted);

                $draft = $locked->revisions()->where('status', RevisionStatus::Draft->value)->latest('round_number')->first();
                if ($draft) {
                    $draft->forceFill([
                        'status' => RevisionStatus::Submitted,
                        'researcher_notes' => $researcherNotes ?: $draft->researcher_notes,
                        'submitted_at' => now(),
                    ])->save();
                }

                $locked->forceFill(['status' => ProtocolStatus::IncompleteResubmitted])->save();

                $priorIntakeDeficiencyIds = ProtocolFeedback::where('protocol_id', $locked->id)
                    ->where('category', 'intake_deficiency')
                    ->pluck('id')
                    ->map(static fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                $this->recordAudit(
                    protocol: $locked,
                    actor: $researcherUser,
                    action: 'Intake Corrections Resubmitted',
                    from: $from,
                    to: ProtocolStatus::IncompleteResubmitted,
                    description: 'Researcher submitted requested intake corrections.' . ($researcherNotes ? " Notes: {$researcherNotes}" : ''),
                    metadata: ['resolved_intake_deficiency_ids' => $priorIntakeDeficiencyIds],
                );

                $this->notifications->notifyRole(
                    role: UserRole::Admin,
                    title: 'Intake Corrections Resubmitted',
                    message: "Researcher resubmitted corrections for {$locked->display_code} (\"{$locked->study_title}\"). Ready for intake re-verification.",
                    type: 'info',
                    protocol: $locked,
                    actionUrl: "/secretariat/intake?protocol={$locked->id}",
                );

                return $locked->fresh();
            }

            if ($from === ProtocolStatus::WaitingForRevision) {
                $this->assertTransition($locked, ProtocolStatus::RevisionSubmitted);

                $nextRound = $locked->current_revision_round + 1;
                $draft = ProtocolRevision::where('protocol_id', $locked->id)
                    ->where('round_number', $nextRound)
                    ->first();

                if (! $draft) {
                    if (blank($researcherNotes)) {
                        throw new InvalidArgumentException('Please upload at least one revised document or provide a response summary before submitting revisions.');
                    }

                    $draft = ProtocolRevision::create([
                        'protocol_id' => $locked->id,
                        'round_number' => $nextRound,
                        'status' => RevisionStatus::Draft,
                    ]);
                }

                if ($draft->documents()->count() === 0 && blank($researcherNotes)) {
                    throw new InvalidArgumentException('Please attach at least one revised file or enter revision response notes.');
                }

                $draft->forceFill([
                    'status' => RevisionStatus::Submitted,
                    'researcher_notes' => $researcherNotes ?: $draft->researcher_notes,
                    'submitted_at' => now(),
                ])->save();

                $locked->forceFill([
                    'status' => ProtocolStatus::RevisionSubmitted,
                    'current_revision_round' => $nextRound,
                ])->save();

                $this->recordAudit(
                    protocol: $locked,
                    actor: $researcherUser,
                    action: "Revision Round {$nextRound} Submitted",
                    from: $from,
                    to: ProtocolStatus::RevisionSubmitted,
                    description: "Researcher submitted revision round #{$nextRound} for Secretariat completeness pre-check.",
                );

                $this->notifications->notifyRole(
                    role: UserRole::Admin,
                    title: "Revision Round #{$nextRound} Awaiting Pre-Check",
                    message: "Protocol {$locked->display_code} (\"{$locked->study_title}\") has a new revision round queued for Secretariat completeness pre-check.",
                    type: 'info',
                    protocol: $locked,
                    actionUrl: "/secretariat/pipeline?tab=revision_precheck&protocol={$locked->id}",
                );

                return $locked->fresh();
            }

            throw new InvalidArgumentException("Protocol cannot accept revision submission in status '{$from->label()}'.");
        });
    }

    /**
     * Secretariat flags intake deficiencies and returns protocol to Incomplete.
     *
     * @param  list<int>  $missingRequirementIds
     */
    public function flagIncomplete(
        Protocol $protocol,
        User $secretariat,
        string $message,
        array $missingRequirementIds = [],
    ): Protocol {
        return DB::transaction(function () use ($protocol, $secretariat, $message, $missingRequirementIds): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $this->assertTransition($locked, ProtocolStatus::Incomplete);

            $locked->forceFill(['status' => ProtocolStatus::Incomplete])->save();

            ProtocolFeedback::create([
                'protocol_id' => $locked->id,
                'revision_id' => $locked->latestRevision?->id,
                'user_id' => $secretariat->id,
                'author_role' => UserRole::Admin->value,
                'category' => 'intake_deficiency',
                'message' => $message,
                'missing_requirement_ids' => array_values(array_map('intval', $missingRequirementIds)),
                'is_visible_to_researcher' => true,
            ]);

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'Flagged Incomplete at Intake',
                from: $from,
                to: ProtocolStatus::Incomplete,
                description: $message,
                metadata: ['missing_requirement_ids' => $missingRequirementIds],
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Action Required: Incomplete Intake Dossier',
                message: "The REO Secretariat found deficiencies in your submission for \"{$locked->study_title}\":\n\n{$message}",
                type: 'warning',
            );

            return $locked->fresh();
        });
    }

    /**
     * Secretariat marks intake complete and schedules Hardcopy Drop-off.
     */
    public function approveIntakeForHardcopy(
        Protocol $protocol,
        User $secretariat,
        ?CarbonInterface $appointmentDate = null,
        ?string $notes = null,
    ): Protocol {
        return DB::transaction(function () use ($protocol, $secretariat, $appointmentDate, $notes): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $this->assertTransition($locked, ProtocolStatus::AwaitingHardcopy);

            $isOrVerified = $locked->or_status === OrStatus::Verified;
            $isCvVerified = in_array($locked->cv_status, ['valid', 'verified'], true);

            if (! $isOrVerified || ! $isCvVerified) {
                throw new InvalidArgumentException('Both Official Receipt (OR) and Curriculum Vitae (CV) must be verified before approving intake and scheduling hardcopy submission.');
            }

            $locked->forceFill([
                'status' => ProtocolStatus::AwaitingHardcopy,
                'or_rejection_remarks' => null,
                'cv_remarks' => null,
            ])->save();

            $priorIntakeDeficiencyIds = ProtocolFeedback::where('protocol_id', $locked->id)
                ->where('category', 'intake_deficiency')
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

            $appointmentText = '';
            if ($appointmentDate !== null) {
                Appointment::create([
                    'protocol_id' => $locked->id,
                    'user_id' => $locked->researcher->user_id,
                    'scheduled_by' => $secretariat->id,
                    'stage' => 'Hardcopy Drop-off',
                    'appointment_date' => $appointmentDate,
                    'status' => 'scheduled',
                    'notes' => $notes,
                ]);
                $appointmentText = "\n\nScheduled Hardcopy Drop-off: " . $appointmentDate->format('F j, Y g:i A');
            }

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'Intake Verified — Awaiting Hardcopy',
                from: $from,
                to: ProtocolStatus::AwaitingHardcopy,
                description: 'Intake dossier, OR, and CV verified. Hardcopy drop-off requested.' . ($notes ? " Notes: {$notes}" : ''),
                metadata: [
                    'intake_cleared' => true,
                    'resolved_intake_deficiency_ids' => $priorIntakeDeficiencyIds,
                ],
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Intake Verified — Hardcopy Submission Required',
                message: "Your digital protocol dossier for \"{$locked->study_title}\" passed Secretariat screening. Please submit the physical hardcopy sets to the WMSU REO office.{$appointmentText}",
                type: 'success',
            );

            return $locked->fresh();
        });
    }

    /**
     * Researcher submits or re-uploads Official Receipt (without deadlock).
     */
    public function submitOrUpdate(
        Protocol $protocol,
        User $researcherUser,
        string $orNumber,
        ?StagedUpload $stagedOr = null,
    ): Protocol {
        return DB::transaction(function () use ($protocol, $researcherUser, $orNumber, $stagedOr): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            if ($locked->or_status === OrStatus::Verified) {
                throw new InvalidArgumentException('Official Receipt has already been verified and cannot be altered.');
            }

            $orReq = $this->findOfficialReceiptRequirement();
            $orReqId = $orReq?->id;

            if ($stagedOr !== null) {
                $priorOrDocs = $this->officialReceiptDocumentsQuery($locked->id, $orReqId)
                    ->where('is_current', true)
                    ->orderByDesc('version')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                $latestPriorOr = $priorOrDocs->first();

                foreach ($priorOrDocs as $oldOrDoc) {
                    $oldOrDoc->forceFill(['is_current' => false])->save();
                }

                $this->attachStagedDocument(
                    protocol: $locked,
                    actor: $researcherUser,
                    staged: $stagedOr,
                    documentRequirementId: $orReqId,
                    supersedesDocumentId: $latestPriorOr?->id,
                    scopeOverride: DocumentScope::OfficialReceipt,
                );
            }

            // Never flip status to IncompleteResubmitted when saving OR — keep current status
            // so researchers in Incomplete can finish uploading remaining files and click
            // "Resubmit Intake Corrections" once everything is ready.
            $from = $locked->status;

            $locked->forceFill([
                'or_number' => trim($orNumber),
                'or_status' => OrStatus::Pending,
                'or_rejection_remarks' => null,
                'or_verified_by' => null,
                'or_verified_at' => null,
            ])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $researcherUser,
                action: 'Official Receipt Submitted',
                from: $from,
                to: $from,
                description: "Submitted Official Receipt #{$locked->or_number} for Secretariat verification.",
            );

            $this->notifications->notifyRole(
                role: UserRole::Admin,
                title: 'Official Receipt Pending Verification',
                message: "Researcher submitted Official Receipt #{$locked->or_number} for {$locked->display_code}.",
                type: 'info',
                protocol: $locked,
                actionUrl: "/secretariat/intake?protocol={$locked->id}",
            );

            return $locked->fresh();
        });
    }

    public function verifyOr(Protocol $protocol, User $secretariat, ?string $orNumber = null): Protocol
    {
        return DB::transaction(function () use ($protocol, $secretariat, $orNumber): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'or_number' => $orNumber !== null && trim($orNumber) !== '' ? trim($orNumber) : $locked->or_number,
                'or_status' => OrStatus::Verified,
                'or_rejection_remarks' => null,
                'or_verified_by' => $secretariat->id,
                'or_verified_at' => now(),
            ])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'Official Receipt Verified',
                from: $locked->status,
                to: $locked->status,
                description: "Verified Official Receipt #{$locked->or_number}.",
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Official Receipt Verified',
                message: "Your Official Receipt #{$locked->or_number} for \"{$locked->study_title}\" has been verified by the REO Secretariat.",
                type: 'success',
                sendEmail: false,
            );

            return $locked->fresh();
        });
    }

    /**
     * Reject OR cleanly WITHOUT deadlocking the protocol (stays editable in-place).
     */
    public function rejectOr(Protocol $protocol, User $secretariat, string $remarks): Protocol
    {
        return DB::transaction(function () use ($protocol, $secretariat, $remarks): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $nextStatus = in_array($from, [
                ProtocolStatus::PendingIntake,
                ProtocolStatus::IncompleteResubmitted,
                ProtocolStatus::AwaitingHardcopy,
            ], true) ? ProtocolStatus::Incomplete : $from;

            $locked->forceFill([
                'or_status' => OrStatus::Rejected,
                'or_rejection_remarks' => $remarks,
                'or_verified_by' => null,
                'or_verified_at' => null,
                'status' => $nextStatus,
            ])->save();

            ProtocolFeedback::create([
                'protocol_id' => $locked->id,
                'revision_id' => $locked->latestRevision?->id,
                'user_id' => $secretariat->id,
                'author_role' => UserRole::Admin->value,
                'category' => 'or_rejection',
                'message' => $remarks,
                'is_visible_to_researcher' => true,
            ]);

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'Official Receipt Rejected',
                from: $from,
                to: $nextStatus,
                description: "Rejected Official Receipt. Remarks: {$remarks}",
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Action Required: Official Receipt Rejected',
                message: "Your Official Receipt for \"{$locked->study_title}\" requires correction and re-upload.\n\nReason: {$remarks}",
                type: 'danger',
            );

            return $locked->fresh();
        });
    }

    public function verifyCv(Protocol $protocol, User $secretariat): Protocol
    {
        return DB::transaction(function () use ($protocol, $secretariat): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'cv_status' => 'valid',
                'cv_remarks' => null,
            ])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'CV Classification Verified',
                from: $locked->status,
                to: $locked->status,
                description: "Verified investigator CV matches project classification ({$locked->project_type} — {$locked->category_name_snapshot}).",
            );

            return $locked->fresh();
        });
    }

    public function invalidateCv(Protocol $protocol, User $secretariat, string $remarks): Protocol
    {
        return DB::transaction(function () use ($protocol, $secretariat, $remarks): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $nextStatus = in_array($from, [
                ProtocolStatus::PendingIntake,
                ProtocolStatus::IncompleteResubmitted,
                ProtocolStatus::AwaitingHardcopy,
            ], true) ? ProtocolStatus::Incomplete : $from;

            $locked->forceFill([
                'cv_status' => 'invalid',
                'cv_remarks' => $remarks,
                'status' => $nextStatus,
            ])->save();

            ProtocolFeedback::create([
                'protocol_id' => $locked->id,
                'revision_id' => $locked->latestRevision?->id,
                'user_id' => $secretariat->id,
                'author_role' => UserRole::Admin->value,
                'category' => 'cv_mismatch',
                'message' => $remarks,
                'is_visible_to_researcher' => true,
            ]);

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'CV Classification Flagged Invalid',
                from: $from,
                to: $nextStatus,
                description: "Flagged CV classification mismatch: {$remarks}",
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Action Required: Project Classification Mismatch',
                message: "Your CV did not match the selected project category for \"{$locked->study_title}\". Please update your classification in the portal.\n\nReason: {$remarks}",
                type: 'warning',
            );

            return $locked->fresh();
        });
    }

    /**
     * Researcher corrects project classification & updates category fee snapshot atomically.
     */
    public function correctCvClassification(
        Protocol $protocol,
        User $researcherUser,
        ResearchCategory $category,
        ?string $adviserName = null,
    ): Protocol {
        return DB::transaction(function () use ($protocol, $researcherUser, $category, $adviserName): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            if ($locked->cv_status !== 'invalid') {
                throw new InvalidArgumentException('Project classification correction is only permitted when CV is flagged invalid.');
            }

            $from = $locked->status;
            $nextStatus = ($from === ProtocolStatus::Incomplete && $locked->or_status !== OrStatus::Rejected)
                ? ProtocolStatus::IncompleteResubmitted
                : $from;

            $locked->forceFill([
                'research_category_id' => $category->id,
                'project_type' => $category->classification,
                'category_name_snapshot' => $category->name,
                'category_fee_snapshot' => $category->fee,
                'adviser_name' => $category->classification === 'Course Requirement'
                    ? (trim((string) $adviserName) ?: $locked->adviser_name)
                    : null,
                'cv_status' => 'pending',
                'cv_remarks' => null,
                'status' => $nextStatus,
            ])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $researcherUser,
                action: 'Project Classification Corrected',
                from: $from,
                to: $nextStatus,
                description: "Researcher updated classification to {$category->classification} — {$category->name} (Fee: PHP {$category->fee}).",
            );

            $this->notifications->notifyRole(
                role: UserRole::Admin,
                title: 'CV Classification Updated by Researcher',
                message: "Researcher updated project classification for {$locked->display_code} to {$category->classification} — {$category->name}. Awaiting re-verification.",
                type: 'info',
                protocol: $locked,
                actionUrl: "/secretariat/intake?protocol={$locked->id}",
            );

            return $locked->fresh();
        });
    }

    /**
     * Secretariat logs hardcopy receipt -> queues protocol for Chair Classification.
     */
    public function logHardcopyReceived(Protocol $protocol, User $secretariat, ?string $notes = null): Protocol
    {
        return DB::transaction(function () use ($protocol, $secretariat, $notes): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $this->assertTransition($locked, ProtocolStatus::AwaitingClassification);

            $locked->forceFill([
                'status' => ProtocolStatus::AwaitingClassification,
                'hardcopy_received_at' => now(),
                'hardcopy_received_by' => $secretariat->id,
            ])->save();

            $locked->appointments()
                ->where('stage', 'Hardcopy Drop-off')
                ->where('status', 'scheduled')
                ->update(['status' => 'completed']);

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'Hardcopy Received',
                from: $from,
                to: ProtocolStatus::AwaitingClassification,
                description: 'Physical hardcopy package received by Secretariat. Queued for Chair review-type classification.' . ($notes ? " Notes: {$notes}" : ''),
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Hardcopy Received — Pending Classification',
                message: "The REO Secretariat confirmed receipt of your hardcopy dossier for \"{$locked->study_title}\". Your protocol is now queued for REO Chair review-type classification.",
                type: 'info',
            );

            $this->notifications->notifyRole(
                role: UserRole::Chair,
                title: 'Protocol Ready for Review-Type Classification',
                message: "Hardcopy received for {$locked->display_code} (\"{$locked->study_title}\"). Please classify as Exempt, Expedited, or Full Board on the Signatory Desk.",
                type: 'info',
                protocol: $locked,
                actionUrl: "/chair/desk?tab=classification&protocol={$locked->id}",
            );

            return $locked->fresh();
        });
    }

    /**
     * Chair classifies protocol into Exempt (fast-track to Chair Decision) or Expedited / Full Board (Needs Reviewer).
     */
    public function classifyProtocol(
        Protocol $protocol,
        User $chair,
        ReviewType $reviewType,
        ?string $notes = null,
    ): Protocol {
        if ($reviewType === ReviewType::Unassigned) {
            throw new InvalidArgumentException('Please choose Exempt, Expedited, or Full Board classification.');
        }

        return DB::transaction(function () use ($protocol, $chair, $reviewType, $notes): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $targetStatus = $reviewType === ReviewType::Exempt
                ? ProtocolStatus::ReadyForChairDecision
                : ProtocolStatus::NeedsReviewer;

            $this->assertTransition($locked, $targetStatus);

            $locked->forceFill([
                'review_type' => $reviewType,
                'status' => $targetStatus,
            ])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $chair,
                action: 'Review Type Classified',
                from: $from,
                to: $targetStatus,
                description: "Committee Chair classified protocol as {$reviewType->label()}." . ($notes ? " Notes: {$notes}" : ''),
                metadata: ['review_type' => $reviewType->value],
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: "Protocol Classified: {$reviewType->label()}",
                message: "The Committee Chair has classified \"{$locked->study_title}\" under the {$reviewType->label()} pathway.",
                type: 'info',
            );

            if ($targetStatus === ProtocolStatus::NeedsReviewer) {
                $this->notifications->notifyRole(
                    role: UserRole::Admin,
                    title: 'Reviewer Assignment Required',
                    message: "Chair classified {$locked->display_code} as {$reviewType->label()}. Please assign ethics reviewers in the Protocol Pipeline.",
                    type: 'info',
                    protocol: $locked,
                    actionUrl: "/secretariat/pipeline?tab=needs_reviewer&protocol={$locked->id}",
                );
            }

            return $locked->fresh();
        });
    }

    /**
     * Additively assign reviewers (NEVER wipes existing reviewers or shifts blind slot numbers).
     *
     * @param  list<int>  $reviewerUserIds
     */
    public function assignReviewers(Protocol $protocol, User $actor, array $reviewerUserIds): Protocol
    {
        $ids = array_values(array_unique(array_map('intval', $reviewerUserIds)));
        if (empty($ids)) {
            throw new InvalidArgumentException('Select at least one reviewer to assign.');
        }

        return DB::transaction(function () use ($protocol, $actor, $ids): Protocol {
            $locked = Protocol::with('researcher')->whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! in_array($from, [
                ProtocolStatus::NeedsReviewer,
                ProtocolStatus::UnderReview,
                ProtocolStatus::ReviewingRevisions,
            ], true)) {
                throw new InvalidArgumentException("Reviewers cannot be assigned when protocol is '{$from->label()}'.");
            }

            $validReviewers = User::query()
                ->whereIn('id', $ids)
                ->where('role', UserRole::Reviewer->value)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            $maxSlot = (int) $locked->reviewerAssignments()->max('blind_slot_number');
            $newlyAssigned = [];

            foreach ($ids as $reviewerId) {
                $reviewerUser = $validReviewers->get($reviewerId);
                if (! $reviewerUser) {
                    throw new InvalidArgumentException("User #{$reviewerId} is not an active Ethics Reviewer.");
                }

                // Conflict of Interest guard: researcher cannot review own protocol
                if ($locked->researcher && $locked->researcher->user_id === $reviewerUser->id) {
                    throw new InvalidArgumentException("Conflict of Interest: {$reviewerUser->full_name} is the investigator on this protocol.");
                }

                $alreadyAssigned = ProtocolReviewerAssignment::where('protocol_id', $locked->id)
                    ->where('reviewer_id', $reviewerUser->id)
                    ->exists();

                if ($alreadyAssigned) {
                    continue;
                }

                $maxSlot++;
                ProtocolReviewerAssignment::create([
                    'protocol_id' => $locked->id,
                    'reviewer_id' => $reviewerUser->id,
                    'revision_round' => $locked->current_revision_round,
                    'assigned_by' => $actor->id,
                    'blind_slot_number' => $maxSlot,
                    'status' => 'assigned',
                ]);

                $newlyAssigned[] = $reviewerUser;
            }

            $nextStatus = $from === ProtocolStatus::NeedsReviewer ? ProtocolStatus::UnderReview : $from;
            if ($nextStatus !== $from) {
                $locked->forceFill(['status' => $nextStatus])->save();
            }

            if (! empty($newlyAssigned)) {
                $names = implode(', ', array_map(static fn (User $u) => $u->full_name, $newlyAssigned));

                $this->recordAudit(
                    protocol: $locked,
                    actor: $actor,
                    action: 'Reviewers Assigned',
                    from: $from,
                    to: $nextStatus,
                    description: "Assigned ethics reviewer(s): {$names}.",
                    metadata: ['reviewer_ids' => array_map(static fn (User $u) => $u->id, $newlyAssigned)],
                );

                foreach ($newlyAssigned as $rev) {
                    $this->notifications->notifyUser(
                        user: $rev,
                        title: 'New Ethics Protocol Assigned for Review',
                        message: "You have been assigned to evaluate protocol {$locked->display_code} (\"{$locked->study_title}\") under {$locked->review_type->label()}.",
                        type: 'assignment',
                        protocol: $locked,
                        actionUrl: "/reviewer/protocols/{$locked->id}",
                    );
                }

                if ($from === ProtocolStatus::NeedsReviewer) {
                    $this->notifications->notifyResearcher(
                        protocol: $locked,
                        title: 'Protocol Under Ethics Review',
                        message: "Your protocol \"{$locked->study_title}\" has been assigned to REO reviewers and is now under formal ethical evaluation.",
                        type: 'info',
                    );
                }
            }

            return $locked->fresh(['reviewerAssignments.reviewer']);
        });
    }

    /**
     * Secretariat Revision Pre-Check: dispatch back to reviewers, fast-track to Chair, or return incomplete.
     */
    public function screenRevision(
        Protocol $protocol,
        User $secretariat,
        string $action,
        ?string $notes = null,
    ): Protocol {
        if (! in_array($action, ['dispatch_reviewers', 'fast_track_chair', 'return_incomplete'], true)) {
            throw new InvalidArgumentException("Unknown revision screening action '{$action}'.");
        }

        return DB::transaction(function () use ($protocol, $secretariat, $action, $notes): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from !== ProtocolStatus::RevisionSubmitted) {
                throw new InvalidArgumentException('Protocol is not currently awaiting revision screening.');
            }

            $latestRevision = $locked->revisions()->latest('round_number')->first();

            if ($action === 'dispatch_reviewers') {
                if ($locked->reviewerAssignments()->count() === 0) {
                    throw new InvalidArgumentException('No reviewers are assigned to this protocol. Assign reviewers first or fast-track to Chair.');
                }

                $this->assertTransition($locked, ProtocolStatus::ReviewingRevisions);

                $locked->forceFill(['status' => ProtocolStatus::ReviewingRevisions])->save();

                if ($latestRevision) {
                    $latestRevision->forceFill([
                        'status' => RevisionStatus::UnderReview,
                        'secretariat_notes' => $notes,
                        'screened_by' => $secretariat->id,
                        'screened_at' => now(),
                    ])->save();
                }

                // Reset ONLY evaluation completion state for the new round (never wipes assignments or blind slots)
                $locked->reviewerAssignments()->update([
                    'revision_round' => $locked->current_revision_round,
                    'status' => 'assigned',
                    'decision' => null,
                    'completed_at' => null,
                ]);

                $this->recordAudit(
                    protocol: $locked,
                    actor: $secretariat,
                    action: 'Revision Dispatched to Reviewers',
                    from: $from,
                    to: ProtocolStatus::ReviewingRevisions,
                    description: "Secretariat verified revision round #{$locked->current_revision_round} completeness and dispatched to assigned reviewers." . ($notes ? " Notes: {$notes}" : ''),
                );

                $this->notifications->notifyAssignedReviewers(
                    protocol: $locked,
                    title: "Revised Protocol Ready for Re-Evaluation (Round #{$locked->current_revision_round})",
                    message: "The researcher submitted revisions for {$locked->display_code} (\"{$locked->study_title}\"). Please review the updated documents.",
                );

                $this->notifications->notifyResearcher(
                    protocol: $locked,
                    title: 'Revision Dispatched to Ethics Reviewers',
                    message: "Your revision round #{$locked->current_revision_round} passed Secretariat screening and is now under reviewer re-evaluation.",
                    type: 'info',
                );

                return $locked->fresh();
            }

            if ($action === 'fast_track_chair') {
                $this->assertTransition($locked, ProtocolStatus::ReadyForChairDecision);
                $locked->forceFill(['status' => ProtocolStatus::ReadyForChairDecision])->save();

                if ($latestRevision) {
                    $latestRevision->forceFill([
                        'status' => RevisionStatus::Screened,
                        'secretariat_notes' => $notes,
                        'screened_by' => $secretariat->id,
                        'screened_at' => now(),
                    ])->save();
                }

                $this->recordAudit(
                    protocol: $locked,
                    actor: $secretariat,
                    action: 'Minor Revision Fast-Tracked to Chair',
                    from: $from,
                    to: ProtocolStatus::ReadyForChairDecision,
                    description: "Secretariat verified minor revision round #{$locked->current_revision_round} and routed directly to Committee Chair." . ($notes ? " Notes: {$notes}" : ''),
                );

                $this->notifications->notifyRole(
                    role: UserRole::Chair,
                    title: 'Revised Protocol Ready for Chair Decision',
                    message: "Secretariat fast-tracked verified minor revisions for {$locked->display_code} (\"{$locked->study_title}\") to your Signatory Desk.",
                    type: 'info',
                    protocol: $locked,
                    actionUrl: "/chair/desk?tab=deliberation&protocol={$locked->id}",
                );

                return $locked->fresh();
            }

            // return_incomplete
            if (blank($notes)) {
                throw new InvalidArgumentException('Remarks explaining missing revision items are required when returning a revision.');
            }

            $this->assertTransition($locked, ProtocolStatus::WaitingForRevision);
            $locked->forceFill(['status' => ProtocolStatus::WaitingForRevision])->save();

            if ($latestRevision) {
                $latestRevision->forceFill([
                    'status' => RevisionStatus::Draft,
                    'secretariat_notes' => $notes,
                    'screened_by' => $secretariat->id,
                    'screened_at' => now(),
                ])->save();
            }

            ProtocolFeedback::create([
                'protocol_id' => $locked->id,
                'revision_id' => $latestRevision?->id,
                'user_id' => $secretariat->id,
                'author_role' => UserRole::Admin->value,
                'category' => 'revision_screening',
                'message' => $notes,
                'is_visible_to_researcher' => true,
            ]);

            $this->recordAudit(
                protocol: $locked,
                actor: $secretariat,
                action: 'Revision Returned Incomplete',
                from: $from,
                to: ProtocolStatus::WaitingForRevision,
                description: "Secretariat returned revision round for additional documents: {$notes}",
            );

            $this->notifications->notifyResearcher(
                protocol: $locked,
                title: 'Action Required: Incomplete Revision Package',
                message: "Your revision package for \"{$locked->study_title}\" was returned during Secretariat pre-check.\n\nRemarks: {$notes}",
                type: 'warning',
            );

            return $locked->fresh();
        });
    }

    /**
     * Save or update a reviewer's per-document remark.
     */
    public function saveDocumentRemark(
        ProtocolDocument $document,
        User $reviewer,
        string $remarks,
        bool $actionRequired = false,
    ): ReviewerDocumentRemark {
        return DB::transaction(function () use ($document, $reviewer, $remarks, $actionRequired): ReviewerDocumentRemark {
            $assignment = ProtocolReviewerAssignment::where('protocol_id', $document->protocol_id)
                ->where('reviewer_id', $reviewer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($assignment->isCompleted()) {
                throw new InvalidArgumentException('Your evaluation for this round is already locked.');
            }

            if ($assignment->status === 'assigned') {
                $assignment->forceFill(['status' => 'in_progress'])->save();
            }

            return ReviewerDocumentRemark::updateOrCreate(
                [
                    'protocol_document_id' => $document->id,
                    'reviewer_id' => $reviewer->id,
                ],
                [
                    'remarks' => trim($remarks),
                    'action_required' => $actionRequired,
                ]
            );
        });
    }

    /**
     * Reviewer submits and locks their evaluation for the current round.
     * Automatically advances protocol to ReadyForChairDecision when ALL assigned reviewers finish.
     */
    public function completeReviewerEvaluation(
        Protocol $protocol,
        User $reviewer,
        string $decision,
        string $summaryRemarks,
    ): Protocol {
        if (! in_array($decision, ['approved', 'minor_modifications', 'major_modifications', 'disapproved'], true)) {
            throw new InvalidArgumentException("Invalid reviewer decision '{$decision}'.");
        }

        return DB::transaction(function () use ($protocol, $reviewer, $decision, $summaryRemarks): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! in_array($from, [ProtocolStatus::UnderReview, ProtocolStatus::ReviewingRevisions], true)) {
                throw new InvalidArgumentException('Protocol is not currently open for reviewer evaluation.');
            }

            $assignment = ProtocolReviewerAssignment::where('protocol_id', $locked->id)
                ->where('reviewer_id', $reviewer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($assignment->isCompleted()) {
                throw new InvalidArgumentException('You have already submitted your final evaluation for this round.');
            }

            $assignment->forceFill([
                'status' => 'completed',
                'decision' => $decision,
                'summary_remarks' => trim($summaryRemarks),
                'completed_at' => now(),
            ])->save();

            $remaining = $locked->reviewerAssignments()
                ->where('status', '!=', 'completed')
                ->count();

            $nextStatus = $remaining === 0 ? ProtocolStatus::ReadyForChairDecision : $from;

            if ($nextStatus !== $from) {
                $locked->forceFill(['status' => $nextStatus])->save();

                if ($locked->latestRevision && $locked->latestRevision->status === RevisionStatus::UnderReview) {
                    $locked->latestRevision->forceFill(['status' => RevisionStatus::Closed])->save();
                }
            }

            $this->recordAudit(
                protocol: $locked,
                actor: $reviewer,
                action: 'Reviewer Evaluation Completed',
                from: $from,
                to: $nextStatus,
                description: "{$assignment->blind_label} completed evaluation (Recommendation: {$decision}).",
                metadata: [
                    'blind_slot' => $assignment->blind_slot_number,
                    'decision' => $decision,
                    'all_reviewers_completed' => $remaining === 0,
                ],
            );

            if ($remaining === 0) {
                $this->notifications->notifyRole(
                    role: UserRole::Chair,
                    title: 'All Reviewer Evaluations Complete — Ready for Verdict',
                    message: "All assigned reviewers have completed evaluation of {$locked->display_code} (\"{$locked->study_title}\"). Ready for Committee Chair deliberation.",
                    type: 'success',
                    protocol: $locked,
                    actionUrl: "/chair/desk?tab=deliberation&protocol={$locked->id}",
                );

                $this->notifications->notifyRole(
                    role: UserRole::Admin,
                    title: 'Protocol Ready for Chair Decision',
                    message: "All assigned reviewers finished evaluating {$locked->display_code}. Routed to Committee Chair Signatory Desk.",
                    type: 'info',
                    protocol: $locked,
                    actionUrl: "/secretariat/pipeline?tab=ready_for_chair&protocol={$locked->id}",
                    sendEmail: false,
                );
            }

            return $locked->fresh(['reviewerAssignments']);
        });
    }

    /**
     * Committee Chair saves editable synthesis notes prior to or alongside verdict.
     */
    public function saveChairSynthesisNotes(Protocol $protocol, User $chair, string $notes): Protocol
    {
        return DB::transaction(function () use ($protocol, $chair, $notes): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();

            $locked->forceFill(['chair_synthesis_notes' => trim($notes)])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $chair,
                action: 'Chair Synthesis Notes Updated',
                from: $locked->status,
                to: $locked->status,
                description: 'Committee Chair updated deliberation synthesis notes.',
            );

            return $locked->fresh();
        });
    }

    /**
     * Committee Chair issues final ethical verdict (Approved / Modifications Required / Disapproved).
     */
    public function issueChairVerdict(
        Protocol $protocol,
        User $chair,
        string $verdict,
        string $synthesisNotes,
        ?CarbonInterface $revisionDeadline = null,
    ): Protocol {
        if (! in_array($verdict, ['approved', 'modifications_required', 'disapproved'], true)) {
            throw new InvalidArgumentException("Invalid Chair verdict '{$verdict}'.");
        }

        if (in_array($verdict, ['modifications_required', 'disapproved'], true) && blank($synthesisNotes)) {
            throw new InvalidArgumentException('Chair synthesis notes / feedback remarks are mandatory for Modifications Required or Disapproved verdicts.');
        }

        return DB::transaction(function () use ($protocol, $chair, $verdict, $synthesisNotes, $revisionDeadline): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            $targetStatus = match ($verdict) {
                'approved' => ProtocolStatus::Approved,
                'modifications_required' => ProtocolStatus::WaitingForRevision,
                'disapproved' => ProtocolStatus::Disapproved,
            };

            $this->assertTransition($locked, $targetStatus);

            $updates = [
                'status' => $targetStatus,
                'chair_decision' => $verdict,
                'chair_synthesis_notes' => trim($synthesisNotes),
            ];

            if ($targetStatus === ProtocolStatus::Approved) {
                $approvedAt = $locked->approved_at ?? now();
                $updates['approved_at'] = $approvedAt;
                $updates['expires_at'] = $locked->expires_at ?? $approvedAt->copy()->addYears((int) config('reo.certificate.validity_years', 1));
            }

            $locked->forceFill($updates)->save();

            if (filled($synthesisNotes)) {
                ProtocolFeedback::create([
                    'protocol_id' => $locked->id,
                    'revision_id' => $locked->latestRevision?->id,
                    'user_id' => $chair->id,
                    'author_role' => UserRole::Chair->value,
                    'category' => 'chair_verdict',
                    'message' => trim($synthesisNotes),
                    'is_visible_to_researcher' => true,
                ]);
            }

            $this->recordAudit(
                protocol: $locked,
                actor: $chair,
                action: 'Committee Chair Verdict Issued',
                from: $from,
                to: $targetStatus,
                description: "Chair issued verdict '{$verdict}'.",
                metadata: [
                    'verdict' => $verdict,
                    'revision_deadline' => $revisionDeadline?->toDateString(),
                ],
            );

            $deadlineLine = $revisionDeadline ? "\n\nRevision Deadline: " . $revisionDeadline->format('F j, Y') : '';

            if ($targetStatus === ProtocolStatus::Approved) {
                $this->notifications->notifyResearcher(
                    protocol: $locked,
                    title: 'Ethics Protocol Approved!',
                    message: "Congratulations! Your research protocol \"{$locked->study_title}\" has been APPROVED by the WMSU REO Chair. Once sealed, your official Cover Letter and Ethics Clearance Certificate will be prepared for physical claiming at the WMSU Research Ethics Office (2nd Floor, Research Center Building, Campus A).",
                    type: 'success',
                );
            } elseif ($targetStatus === ProtocolStatus::WaitingForRevision) {
                $this->notifications->notifyResearcher(
                    protocol: $locked,
                    title: 'Revisions Required by Committee Chair',
                    message: "Your protocol \"{$locked->study_title}\" requires modifications prior to ethics clearance. Please open your Revision Workspace to inspect your Result of Review / Recommendation Letter and committee feedback, then upload updated documents.{$deadlineLine}\n\nChair Summary:\n{$synthesisNotes}",
                    type: 'warning',
                );
            } else {
                $this->notifications->notifyResearcher(
                    protocol: $locked,
                    title: 'Protocol Disapproved',
                    message: "After committee deliberation, your research protocol \"{$locked->study_title}\" has been DISAPPROVED.\n\nCommittee Rationale:\n{$synthesisNotes}",
                    type: 'danger',
                );
            }

            $this->notifications->notifyRole(
                role: UserRole::Admin,
                title: "Chair Issued Verdict: {$targetStatus->label()}",
                message: "Chair issued '{$verdict}' on {$locked->display_code} (\"{$locked->study_title}\").",
                type: 'info',
                protocol: $locked,
                actionUrl: "/secretariat/pipeline?protocol={$locked->id}",
                sendEmail: false,
            );

            return $locked->fresh();
        });
    }

    /**
     * Controlled status revert with strict governance guard and full audit trail.
     */
    public function revertStatus(Protocol $protocol, User $actor, ProtocolStatus $targetStatus, string $reason): Protocol
    {
        if (blank($reason)) {
            throw new InvalidArgumentException('A written justification is required to revert protocol status.');
        }

        return DB::transaction(function () use ($protocol, $actor, $targetStatus, $reason): Protocol {
            $locked = Protocol::whereKey($protocol->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from->isTerminal() && ! $actor->isChair()) {
                throw new InvalidArgumentException('Only the Committee Chair may revert a terminal verdict.');
            }

            $locked->forceFill(['status' => $targetStatus])->save();

            $this->recordAudit(
                protocol: $locked,
                actor: $actor,
                action: 'Protocol Status Reverted',
                from: $from,
                to: $targetStatus,
                description: "Reverted status from {$from->label()} to {$targetStatus->label()}. Reason: {$reason}",
            );

            return $locked->fresh();
        });
    }

    /**
     * Check whether a Recommendation Letter has already been generated for the protocol's current review round.
     */
    public function hasRecommendationLetterForCurrentRound(Protocol $protocol): bool
    {
        $currentRound = (int) $protocol->current_revision_round;

        $currentRevisionIds = $protocol->revisions()
            ->where('round_number', $currentRound)
            ->pluck('id');

        if ($currentRevisionIds->isEmpty()) {
            return false;
        }

        return ProtocolDocument::where('protocol_id', $protocol->id)
            ->where('role_scope', DocumentScope::RecommendationLetter->value)
            ->whereIn('revision_id', $currentRevisionIds)
            ->exists();
    }

    /**
     * Check whether ALL assigned reviewers completed evaluation and unanimously recommended Approval.
     */
    public function allAssignedReviewersApproved(Protocol $protocol): bool
    {
        $assignments = $protocol->relationLoaded('reviewerAssignments')
            ? $protocol->reviewerAssignments
            : $protocol->reviewerAssignments()->get();

        if ($assignments->isEmpty()) {
            return false;
        }

        $completedAssignments = $assignments->where('status', 'completed');

        return $completedAssignments->count() === $assignments->count()
            && $completedAssignments->every(static fn (ProtocolReviewerAssignment $a): bool => $a->decision === 'approved');
    }

    /**
     * Check whether any completed reviewer evaluation requested modifications or disapproval.
     */
    public function anyReviewerRequestedModifications(Protocol $protocol): bool
    {
        $assignments = $protocol->relationLoaded('reviewerAssignments')
            ? $protocol->reviewerAssignments
            : $protocol->reviewerAssignments()->get();

        return $assignments
            ->where('status', 'completed')
            ->contains(static fn (ProtocolReviewerAssignment $a): bool => in_array(
                $a->decision,
                ['minor_modifications', 'major_modifications', 'disapproved'],
                true
            ));
    }

    private function isOfficialReceiptRequirement(?DocumentRequirement $requirement): bool
    {
        if (! $requirement) {
            return false;
        }

        $slug = strtolower((string) ($requirement->slug ?? ''));
        $name = strtolower((string) ($requirement->name ?? ''));

        return str_contains($slug, 'official-receipt') || str_contains($name, 'official receipt');
    }

    private function findOfficialReceiptRequirement(): ?DocumentRequirement
    {
        $exact = DocumentRequirement::where('slug', 'official-receipt')->first();
        if ($exact) {
            return $exact;
        }

        return DocumentRequirement::query()
            ->orderBy('id')
            ->get()
            ->first(fn (DocumentRequirement $req): bool => $this->isOfficialReceiptRequirement($req));
    }

    /**
     * Query all Official Receipt documents for a protocol matching EITHER role_scope = OfficialReceipt
     * OR document_requirement_id = $orRequirementId.
     */
    private function officialReceiptDocumentsQuery(int $protocolId, ?int $orRequirementId)
    {
        return ProtocolDocument::where('protocol_id', $protocolId)
            ->where(function ($q) use ($orRequirementId): void {
                $q->where('role_scope', DocumentScope::OfficialReceipt->value);
                if ($orRequirementId !== null) {
                    $q->orWhere('document_requirement_id', $orRequirementId);
                }
            });
    }

    private function resolveTargetRevisionForUpload(Protocol $protocol, User $actor, DocumentScope $scope): ProtocolRevision
    {
        if ($actor->isReviewer() || $scope === DocumentScope::ReviewerEvaluation) {
            return $protocol->revisions()->latest('round_number')->first()
                ?? ProtocolRevision::create([
                    'protocol_id' => $protocol->id,
                    'round_number' => $protocol->current_revision_round,
                    'status' => RevisionStatus::UnderReview,
                ]);
        }

        if ($protocol->status === ProtocolStatus::WaitingForRevision) {
            $nextRound = $protocol->current_revision_round + 1;

            return ProtocolRevision::firstOrCreate(
                [
                    'protocol_id' => $protocol->id,
                    'round_number' => $nextRound,
                ],
                [
                    'status' => RevisionStatus::Draft,
                ]
            );
        }

        // Intake correction / OR re-upload attaches to current round
        return $protocol->revisions()->where('round_number', $protocol->current_revision_round)->first()
            ?? ProtocolRevision::create([
                'protocol_id' => $protocol->id,
                'round_number' => $protocol->current_revision_round,
                'status' => RevisionStatus::Draft,
            ]);
    }

    private function assertTransition(Protocol $protocol, ProtocolStatus $target): void
    {
        if (! $protocol->status->canTransitionTo($target)) {
            throw new RuntimeException(
                "Invalid workflow transition from '{$protocol->status->label()}' to '{$target->label()}'."
            );
        }
    }

    private function recordAudit(
        Protocol $protocol,
        ?User $actor,
        string $action,
        ?ProtocolStatus $from,
        ?ProtocolStatus $to,
        string $description,
        array $metadata = [],
    ): ProtocolAuditLog {
        return ProtocolAuditLog::create([
            'protocol_id' => $protocol->id,
            'user_id' => $actor?->id,
            'action' => $action,
            'from_status' => $from?->value,
            'to_status' => $to?->value,
            'description' => $description,
            'metadata' => empty($metadata) ? null : $metadata,
            'ip_address' => request()?->ip(),
        ]);
    }
}
