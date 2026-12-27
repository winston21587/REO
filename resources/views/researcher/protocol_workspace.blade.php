@php
    $isIncompleteStatus = $protocol->status->value === 'incomplete';
    $isWaitingRevision = $protocol->status->value === 'waiting_for_revision';

    $needsAction = in_array($protocol->status->value, ['incomplete', 'waiting_for_revision'], true)
        || $protocol->or_status->value === 'rejected'
        || $protocol->cv_status === 'invalid';

    $upcomingAppointment = $protocol->appointments->firstWhere('status', 'scheduled');
    $canUpload = (bool) ($permissions['canUploadDocuments'] ?? false);
    $canSubmitRevision = (bool) ($permissions['canSubmitRevision'] ?? false);
    $canUpdateOr = (bool) ($permissions['canUpdateOr'] ?? false);
    $canCorrectCv = (bool) ($permissions['canCorrectCv'] ?? false);

    $uploadableRequirements = $uploadableRequirements ?? $requirements;
    $stillMissingRequirementIds = $stillMissingRequirementIds ?? $missingRequirementIds;
    $resolvedMissingRequirementIds = $resolvedMissingRequirementIds ?? [];
    $orRequestedBySecretariat = (bool) ($orRequestedBySecretariat ?? false);
    $orResolvedAfterFlag = (bool) ($orResolvedAfterFlag ?? false);
    $activeRevisionDirectives = $activeRevisionDirectives ?? [];
    $latestRecommendationLetter = $latestRecommendationLetter ?? $officialLetters->first();

    // Non-OR missing & newly resolved requirements (strictly scoped to active Incomplete intake deficiencies)
    $stillMissingNonOrRequirements = $isIncompleteStatus
        ? $uploadableRequirements->whereIn('id', $stillMissingRequirementIds)->values()
        : collect();
    $resolvedMissingNonOrRequirements = $isIncompleteStatus
        ? $uploadableRequirements->whereIn('id', $resolvedMissingRequirementIds)->values()
        : collect();

    $actionRequiredRemarksCount = collect($anonymizedReviewerRemarks)->where('action_required', true)->count();

    $initialDocId = $viewerDocuments[0]['id'] ?? null;
    $classifications = $categoriesByClassification->keys()->values()->all();

    $defaultRailTab = ($needsAction || $errors->any()) ? 'action' : 'letters';

    $feeAmount = (float) $protocol->category_fee_snapshot;
    $feeDisplay = $feeAmount <= 0
        ? 'Fee Exempt'
        : '₱' . number_format($feeAmount, $feeAmount == floor($feeAmount) ? 0 : 2);

    // Unified Researcher Timeline (Committee Notices, Revision Rounds, Appointments)
    $timelineItems = collect();

    foreach ($feedbacks as $fb) {
        $ts = ! empty($fb['created_at']) ? \Illuminate\Support\Carbon::parse($fb['created_at']) : null;
        $isResolvedFb = (bool) ($fb['is_resolved'] ?? false);
        $timelineItems->push([
            'key' => 'fb-' . $fb['id'],
            'group' => 'feedback',
            'kind' => $fb['author_label'] ?? 'Research Ethics Office',
            'tone' => $isResolvedFb ? 'reo-status-neutral' : 'reo-status-triage',
            'is_resolved' => $isResolvedFb,
            'title' => ucwords(str_replace('_', ' ', (string) ($fb['category'] ?? 'Official Notice'))),
            'body' => (string) ($fb['message'] ?? ''),
            'meta' => $ts ? $ts->format('M d, Y · g:i A') : '',
            'sort_ts' => $ts?->timestamp ?? 0,
        ]);
    }

    foreach ($protocol->revisions as $rev) {
        $notes = collect([
            $rev->researcher_notes ? 'Your response: ' . $rev->researcher_notes : null,
            $rev->secretariat_notes ? 'Secretariat: ' . $rev->secretariat_notes : null,
        ])->filter()->implode("\n");

        $timelineItems->push([
            'key' => 'rev-' . $rev->id,
            'group' => 'rounds',
            'kind' => $rev->status->label(),
            'tone' => 'reo-status-review',
            'is_resolved' => false,
            'title' => $rev->round_number === 0 ? 'Initial Submission (Round 0)' : "Revision Round {$rev->round_number}",
            'body' => $notes,
            'meta' => ($rev->submitted_at ?? $rev->created_at)?->format('M d, Y · g:i A') ?? 'Draft',
            'sort_ts' => ($rev->submitted_at ?? $rev->created_at)?->timestamp ?? 0,
        ]);
    }

    foreach ($protocol->appointments as $appt) {
        $timelineItems->push([
            'key' => 'appt-' . $appt->id,
            'group' => 'rounds',
            'kind' => ucfirst((string) $appt->status),
            'tone' => $appt->status === 'completed' ? 'reo-status-approved' : 'reo-status-triage',
            'is_resolved' => false,
            'title' => 'Appointment: ' . $appt->stage . ($appt->appointment_date ? ' (' . $appt->appointment_date->format('M d, Y') . ')' : ''),
            'body' => (string) ($appt->notes ?? ''),
            'meta' => $appt->appointment_date?->format('M d, Y') ?? '',
            'sort_ts' => ($appt->appointment_date ?? $appt->created_at)?->timestamp ?? 0,
        ]);
    }

    $timelineItems = $timelineItems->sortByDesc('sort_ts')->values();
    $feedbackTimelineCount = $timelineItems->where('group', 'feedback')->count();
    $roundsTimelineCount = $timelineItems->where('group', 'rounds')->count();
@endphp

<x-layouts.app
    :title="$protocol->display_code . ' Protocol Workspace'"
    :subtitle="$protocol->study_title"
>
    <x-slot:actions>
        <a href="{{ route('researcher.dashboard') }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            <span class="hidden sm:inline">My Protocols</span>
            <span class="sm:hidden">Protocols</span>
        </a>
    </x-slot:actions>

    <div
        x-data="{
            ...reoRevisionUploader({
                userId: @js($userId),
                protocolId: @js($protocol->id),
                attachUrl: @js(route('researcher.protocols.documents.attach', $protocol)),
                submitRevisionUrl: @js(route('researcher.protocols.revisions.submit', $protocol)),
                requirements: @js($requirementsJson),
                existingDocumentsCount: @js($existingDocumentsCount),
                existingDocumentsBytes: @js($existingDocumentsBytes),
                limits: @js($uploadLimits),
                initialNotes: @js($activeDraftRevision?->researcher_notes ?? '')
            }),
            activeRailTab: @js($defaultRailTab),
            timelineFilter: 'all',
            activeReplaceDocId: null,
            deletingDocId: null,
            draftList: @js($draftDocuments->map(static fn ($d) => [
                'id' => $d->id,
                'slot_label' => $d->slot_label_snapshot,
                'original_filename' => $d->original_filename,
                'size_bytes' => (int) $d->size_bytes,
                'version' => (int) $d->version,
                'delete_url' => route('researcher.protocols.documents.destroy', ['protocol' => $protocol->id, 'document' => $d->id]),
            ])->values()->all()),
            findRequirement(reqId) {
                return this.requirements.find((r) => String(r.id) === String(reqId)) || null;
            },
            focusDocument(docId, revealReplace = false) {
                window.dispatchEvent(new CustomEvent('reo:focus-document', {
                    detail: { protocolId: @js($protocol->id), documentId: docId }
                }));
                if (revealReplace) {
                    this.activeReplaceDocId = docId;
                }
            },
            async deleteDraftDocument(doc) {
                if (!doc?.delete_url || this.deletingDocId) return;
                const ok = await window.reoConfirm({
                    title: 'Remove Draft Document',
                    message: 'Remove ' + doc.original_filename + ' from your unsubmitted working draft? Previously committed files will be restored.',
                    confirmText: 'Remove File',
                    cancelText: 'Keep File',
                    variant: 'danger'
                });
                if (!ok) return;

                this.deletingDocId = doc.id;
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                    const response = await fetch(doc.delete_url, {
                        method: 'DELETE',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        window.reoToast?.('error', 'Unable to Remove File', payload.message || 'Draft deletion failed.');
                        return;
                    }
                    this.draftList = this.draftList.filter((d) => String(d.id) !== String(doc.id));
                    window.dispatchEvent(new CustomEvent('reo:document-deleted', {
                        detail: {
                            protocolId: @js($protocol->id),
                            deletedId: doc.id,
                            restoredDocumentId: payload.restored_document_id || null
                        }
                    }));
                    window.reoToast?.('success', 'Draft Removed', payload.message || 'Draft file removed.');
                } catch {
                    window.reoToast?.('error', 'Network Error', 'Could not reach server to remove draft file.');
                } finally {
                    this.deletingDocId = null;
                }
            }
        }"
        @reo:document-attached.window="
            if (String($event.detail?.protocolId) === String(@js($protocol->id)) && $event.detail?.document) {
                const doc = $event.detail.document;
                if (doc.can_delete && !draftList.some((d) => String(d.id) === String(doc.id))) {
                    draftList.unshift({
                        id: doc.id,
                        slot_label: doc.slot_label,
                        original_filename: doc.original_filename,
                        size_bytes: doc.size_bytes,
                        version: doc.version,
                        delete_url: doc.delete_url
                    });
                }
            }
        "
        class="space-y-4"
    >
        {{-- Compact Context Header Bar --}}
        <section class="reo-card overflow-hidden">
            <div class="px-4 sm:px-5 py-3.5 space-y-2">
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <span class="reo-code">{{ $protocol->display_code }}</span>
                    @if ($protocol->reoc_code && $protocol->protocol_code && $protocol->reoc_code !== $protocol->protocol_code)
                        <span class="reo-code">{{ $protocol->protocol_code }}</span>
                    @endif
                    <x-ui.status-badge :status="$protocol->status" />
                    <span class="text-xs font-semibold text-ink-secondary">{{ $protocol->review_type->label() }}</span>
                    @if ($protocol->approved_at && $protocol->expires_at)
                        <span class="text-xs font-semibold text-status-approved reo-tabular">&middot; Valid until {{ $protocol->expires_at->format('M d, Y') }}</span>
                    @elseif ((int) $protocol->current_revision_round > 0)
                        <span class="text-xs text-ink-muted reo-tabular">&middot; Rev Round {{ (int) $protocol->current_revision_round }}</span>
                    @endif
                </div>

                <h2 class="font-heading text-base sm:text-lg font-bold text-ink leading-snug break-words">
                    {{ $protocol->study_title }}
                </h2>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                    <span class="font-medium text-ink-secondary">{{ $protocol->project_type }} &middot; {{ $protocol->category_name_snapshot }}</span>
                    <span aria-hidden="true">&middot;</span>
                    <span class="reo-tabular">{{ $feeDisplay }}</span>
                    <span aria-hidden="true">&middot;</span>
                    <span class="inline-flex items-center gap-1">
                        <span>OR:</span>
                        <x-ui.status-badge :status="$protocol->or_status" />
                    </span>
                    <span aria-hidden="true">&middot;</span>
                    <span class="inline-flex items-center gap-1">
                        <span>CV:</span>
                        <x-ui.status-badge :status="$protocol->cv_status ?: 'pending'" />
                    </span>
                </div>
            </div>

            @if ($upcomingAppointment)
                @php
                    $isPickupAppt = in_array(strtolower(trim((string) ($upcomingAppointment->stage ?? ''))), ['certificate pickup', 'certificate_pickup'], true);
                @endphp
                <div class="px-4 sm:px-5 py-2.5 {{ $isPickupAppt ? 'bg-emerald-50/85' : 'bg-amber-50/85' }} border-t border-hairline-subtle flex flex-wrap items-center justify-between gap-2 text-xs">
                    <span class="font-bold uppercase tracking-wider {{ $isPickupAppt ? 'text-status-approved' : 'text-status-triage' }}">
                        Scheduled {{ $upcomingAppointment->stage ?: 'Appointment' }}
                    </span>
                    <span class="text-ink font-medium reo-tabular">
                        {{ $upcomingAppointment->appointment_date?->format('M d, Y · g:i A') }}
                        @if ($upcomingAppointment->notes)
                            ({{ $upcomingAppointment->notes }})
                        @endif
                    </span>
                </div>
            @endif
        </section>

        {{-- Calm 2-Pane Researcher Workspace Studio (Natural unified window scroll — zero nested rail scroll trap) --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            {{-- Left / Main Pane: Interactive Document Viewer --}}
            <div class="lg:col-span-7 xl:col-span-8 min-w-0 lg:sticky lg:top-[76px]">
                <x-ui.document-viewer
                    :protocol-id="$protocol->id"
                    :documents="$viewerDocuments"
                    :initial-document-id="$initialDocId"
                    :show-version-filter="true"
                    height-class="lg:h-[calc(100dvh-6.5rem)] lg:min-h-[600px]"
                />
            </div>

            {{-- Right Operational Rail: 3 Focused Segmented Tabs (expands naturally with browser window scroll) --}}
            <aside class="lg:col-span-5 xl:col-span-4 min-w-0">
                <div class="reo-card overflow-hidden flex flex-col">
                    {{-- 3-Tab Segmented Switcher --}}
                    <div class="p-2.5 border-b border-hairline-subtle bg-surface-50 shrink-0">
                        <div class="reo-segmented grid-cols-3" role="tablist" aria-label="Researcher workspace panels">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'action').toString()"
                                @click="activeRailTab = 'action'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'action' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>{{ $needsAction ? 'Action Required' : 'Revisions' }}</span>
                                @if ($needsAction)
                                    <span class="w-1.5 h-1.5 rounded-full bg-status-action shrink-0" aria-hidden="true"></span>
                                @endif
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'letters').toString()"
                                @click="activeRailTab = 'letters'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'letters' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span class="truncate">Overview &amp; Letters</span>
                                @if ($officialLetters->isNotEmpty())
                                    <span class="reo-tabular text-[11px] opacity-80">({{ $officialLetters->count() }})</span>
                                @endif
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'timeline').toString()"
                                @click="activeRailTab = 'timeline'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'timeline' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Timeline</span>
                            </button>
                        </div>
                    </div>

                    {{-- Focused Active Panel Body (no inner max-height / overflow-y scroll trap) --}}
                    <div class="p-4 sm:p-5">
                        {{-- TAB 1: ACTION & REVISIONS --}}
                        <div
                            x-show="activeRailTab === 'action'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-5"
                        >
                            {{-- 1. Requested Changes Checklist (Strictly stage-aware: Incomplete intake vs WaitingForRevision review cycle) --}}
                            @if ($needsAction)
                                <div class="rounded-xl bg-rose-50/80 p-3.5 space-y-2.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold text-ink">Requested Changes Checklist</span>
                                        <span class="reo-status reo-status-action !text-[10px]">Action Required</span>
                                    </div>
                                    <ul class="space-y-2 text-ink-secondary">
                                        @if ($protocol->or_status->value === 'rejected')
                                            <li class="flex items-start justify-between gap-2">
                                                <span><strong class="text-status-action">OR Rejected:</strong> {{ $protocol->or_rejection_remarks ?: 'Re-upload a valid Official Receipt.' }}</span>
                                                <a href="#or-panel" class="font-semibold text-crimson hover:underline shrink-0">Fix OR</a>
                                            </li>
                                        @elseif ($orRequestedBySecretariat && ! $orResolvedAfterFlag)
                                            <li class="flex items-start justify-between gap-2">
                                                <span><strong class="text-status-action">Official Receipt (OR):</strong> Requested by Secretariat — submit OR number and receipt copy below.</span>
                                                <a href="#or-panel" class="font-semibold text-crimson hover:underline shrink-0">Submit OR</a>
                                            </li>
                                        @elseif ($orRequestedBySecretariat && $orResolvedAfterFlag)
                                            <li class="flex items-center justify-between gap-2">
                                                <span><strong class="text-status-approved">Official Receipt (OR):</strong> Uploaded and ready for verification.</span>
                                                <span class="reo-status reo-status-approved !text-[10px] shrink-0">Resolved</span>
                                            </li>
                                        @endif

                                        @if ($protocol->cv_status === 'invalid')
                                            <li class="flex items-start justify-between gap-2">
                                                <span><strong class="text-status-triage">CV Mismatch:</strong> {{ $protocol->cv_remarks ?: 'Update your project classification.' }}</span>
                                                <a href="#cv-panel" class="font-semibold text-crimson hover:underline shrink-0">Fix CV</a>
                                            </li>
                                        @endif

                                        @if ($isIncompleteStatus && $stillMissingNonOrRequirements->isNotEmpty())
                                            <li class="space-y-1">
                                                <span class="font-semibold text-status-action block">Missing Documents ({{ $stillMissingNonOrRequirements->count() }}):</span>
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($stillMissingNonOrRequirements as $mReq)
                                                        <span class="reo-code !text-[11px] !bg-surface-card">{{ $mReq->name }}</span>
                                                    @endforeach
                                                </div>
                                            </li>
                                        @endif

                                        @if ($isIncompleteStatus && $resolvedMissingNonOrRequirements->isNotEmpty())
                                            <li class="space-y-1">
                                                <span class="font-semibold text-status-approved block">Resolved / Ready to Resubmit ({{ $resolvedMissingNonOrRequirements->count() }}):</span>
                                                <div class="flex flex-wrap gap-1.5">
                                                    @foreach ($resolvedMissingNonOrRequirements as $rReq)
                                                        <span class="reo-code !text-[11px] !bg-emerald-50 !text-status-approved">{{ $rReq->name }}</span>
                                                    @endforeach
                                                </div>
                                            </li>
                                        @endif

                                        @if ($isWaitingRevision)
                                            @foreach ($activeRevisionDirectives as $directive)
                                                <li class="rounded-lg bg-surface-card/90 p-2.5 space-y-1.5">
                                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                                        <span class="font-bold text-ink">{{ $directive['label'] }}</span>
                                                        @if ($directive['category'] === 'recommendation_letter' && $latestRecommendationLetter)
                                                            <button
                                                                type="button"
                                                                @click="focusDocument({{ $latestRecommendationLetter->id }}, false)"
                                                                class="font-semibold text-crimson hover:underline cursor-pointer shrink-0"
                                                            >
                                                                Preview Letter
                                                            </button>
                                                        @endif
                                                    </div>
                                                    <p class="text-ink-secondary leading-relaxed whitespace-pre-line break-words">{{ $directive['message'] }}</p>
                                                </li>
                                            @endforeach

                                            <li>
                                                <strong class="text-ink">Revisions Requested:</strong> Address {{ count($anonymizedReviewerRemarks) }} anonymized reviewer remark(s) ({{ $actionRequiredRemarksCount }} requiring file updates), upload revised documents below, then submit your revision package.
                                            </li>
                                        @endif
                                    </ul>
                                </div>
                            @elseif (! $canUpload && ! $canSubmitRevision && empty($anonymizedReviewerRemarks) && empty($anonymizedReviewerSummaries))
                                <div class="rounded-xl bg-surface-muted/75 p-4 text-xs text-ink-secondary leading-relaxed">
                                    No revisions or corrections are currently required for this protocol. You will be notified as soon as the REO updates your review status.
                                </div>
                            @endif

                            {{-- 2. Anonymized Reviewer Remarks (SOP 4.3: Strictly Reviewer 1 / Reviewer 2, Zero Reviewer PII) --}}
                            @if (! empty($anonymizedReviewerRemarks) || ! empty($anonymizedReviewerSummaries))
                                <div class="space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-xs font-bold uppercase tracking-wider text-ink-secondary">Ethics Reviewer Remarks (SOP 4.3)</h3>
                                        <span class="text-xs text-ink-muted reo-tabular">{{ count($anonymizedReviewerRemarks) }}</span>
                                    </div>

                                    <div class="divide-y divide-hairline-subtle rounded-xl bg-surface-muted/65 overflow-hidden">
                                        @foreach ($anonymizedReviewerSummaries as $summary)
                                            <div class="p-3.5 space-y-1 text-xs">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="font-bold uppercase tracking-wider text-crimson">{{ $summary['blind_label'] }} Summary</span>
                                                    @if ($summary['revision_round'] > 0)
                                                        <span class="text-[11px] text-ink-muted reo-tabular">Round {{ $summary['revision_round'] }}</span>
                                                    @endif
                                                </div>
                                                <p class="text-ink-secondary leading-relaxed whitespace-pre-line">{{ $summary['summary_remarks'] }}</p>
                                            </div>
                                        @endforeach

                                        @foreach ($anonymizedReviewerRemarks as $remark)
                                            @php
                                                $docId = (int) $remark['protocol_document_id'];
                                                $matchingDoc = $visibleDocuments->firstWhere('id', $docId);
                                                $matchingReqId = $matchingDoc?->document_requirement_id;
                                            @endphp
                                            <div class="p-3.5 space-y-2 text-xs">
                                                <button
                                                    type="button"
                                                    @click="focusDocument({{ $docId }}, {{ $canUpload ? 'true' : 'false' }})"
                                                    class="w-full text-left space-y-1 group"
                                                >
                                                    <div class="flex items-center justify-between gap-2">
                                                        <span class="font-bold uppercase tracking-wider text-ink">{{ $remark['blind_label'] }}</span>
                                                        @if ($remark['action_required'])
                                                            <span class="reo-status reo-status-action !text-[10px]">Action Required</span>
                                                        @else
                                                            <span class="reo-status reo-status-neutral !text-[10px]">Note</span>
                                                        @endif
                                                    </div>
                                                    <p class="font-semibold text-crimson group-hover:underline break-words" title="{{ $remark['original_filename'] }}">
                                                        {{ $remark['slot_label'] }}: {{ $remark['original_filename'] }}
                                                    </p>
                                                    <p class="text-ink-secondary leading-relaxed whitespace-pre-line">{{ $remark['remarks'] }}</p>
                                                </button>

                                                @if ($canUpload)
                                                    <div
                                                        x-show="activeReplaceDocId === {{ $docId }}"
                                                        x-cloak
                                                        x-transition:enter="transition ease-out duration-150"
                                                        x-transition:enter-start="opacity-0"
                                                        x-transition:enter-end="opacity-100"
                                                        class="pt-2 border-t border-hairline-subtle space-y-2"
                                                    >
                                                        <div class="flex items-center justify-between gap-2">
                                                            <span class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Replace This File</span>
                                                            <button type="button" @click="activeReplaceDocId = null" class="text-xs font-medium text-ink-muted hover:text-ink">Hide</button>
                                                        </div>
                                                        <div class="reo-dropzone !min-h-[72px] !p-2.5">
                                                            <input
                                                                type="file"
                                                                id="replace-doc-{{ $docId }}-remark-{{ $remark['id'] }}"
                                                                class="sr-only"
                                                                :accept="acceptStringFor(findRequirement({{ $matchingReqId ? (int) $matchingReqId : 'null' }}))"
                                                                @change="replaceDocument({{ $docId }}, findRequirement({{ $matchingReqId ? (int) $matchingReqId : 'null' }}), $event)"
                                                            >
                                                            <label for="replace-doc-{{ $docId }}-remark-{{ $remark['id'] }}" class="reo-btn reo-btn-secondary reo-btn-sm">
                                                                Choose Revised File
                                                            </label>
                                                        </div>
                                                        <p x-show="slotErrors['doc-{{ $docId }}']" x-cloak class="reo-error-text" x-text="slotErrors['doc-{{ $docId }}']"></p>
                                                        <template x-for="rf in filesForDocument({{ $docId }})" :key="rf.id">
                                                            <div class="text-xs flex items-center justify-between gap-2 bg-surface-card rounded-lg px-3 py-2">
                                                                <span class="truncate font-medium text-ink" x-text="rf.originalFilename"></span>
                                                                <span x-show="rf.attachedDocumentId" class="reo-status reo-status-approved !text-[10px] shrink-0">Replaced</span>
                                                                <span x-show="!rf.attachedDocumentId && rf.status === 'uploading'" class="reo-status reo-status-assigned !text-[10px] shrink-0" x-text="rf.progressPct + '%'"></span>
                                                                <span x-show="rf.status === 'error'" class="reo-status reo-status-action !text-[10px] shrink-0">Error</span>
                                                            </div>
                                                        </template>
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            {{-- 3. Unified Official Receipt (OR) Card (Single Place for OR Number + Receipt File Upload) --}}
                            @if ($canUpdateOr || $protocol->or_status->value === 'rejected' || $orRequestedBySecretariat)
                                <div id="or-panel" class="pt-4 border-t border-hairline-subtle space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Official Receipt (OR)</h3>
                                        <x-ui.status-badge :status="$protocol->or_status" />
                                    </div>

                                    <form
                                        method="POST"
                                        action="{{ route('researcher.protocols.or.store', $protocol) }}"
                                        enctype="multipart/form-data"
                                        x-data="{ submittingOr: false }"
                                        @submit="submittingOr = true"
                                        class="space-y-3"
                                    >
                                        @csrf

                                        @if ($protocol->or_status->value === 'rejected' && filled($protocol->or_rejection_remarks))
                                            <div class="rounded-xl bg-rose-50/80 p-3 text-xs text-ink-secondary">
                                                <strong class="font-bold text-status-action uppercase tracking-wider block mb-0.5">Rejection Remarks</strong>
                                                {{ $protocol->or_rejection_remarks }}
                                            </div>
                                        @elseif ($orRequestedBySecretariat && ! $orResolvedAfterFlag)
                                            <div class="rounded-xl bg-amber-50/85 p-3 text-xs text-ink-secondary">
                                                <strong class="font-bold text-status-triage uppercase tracking-wider block mb-0.5">Requested by Secretariat</strong>
                                                Enter your WMSU Official Receipt number and upload a clear receipt image or PDF here to complete your intake dossier.
                                            </div>
                                        @elseif ($orRequestedBySecretariat && $orResolvedAfterFlag)
                                            <div class="rounded-xl bg-emerald-50/85 p-3 text-xs text-ink-secondary">
                                                <strong class="font-bold text-status-approved uppercase tracking-wider block mb-0.5">Resolved / Ready to Resubmit</strong>
                                                Your updated Official Receipt file is attached and queued for Secretariat verification.
                                            </div>
                                        @endif

                                        <div>
                                            <label for="workspace_or_number" class="reo-label">Official Receipt Number *</label>
                                            <input
                                                id="workspace_or_number"
                                                name="or_number"
                                                type="text"
                                                value="{{ old('or_number', $protocol->or_number) }}"
                                                required
                                                maxlength="100"
                                                placeholder="Enter WMSU Official Receipt number"
                                                @class(['reo-input reo-tabular', 'reo-input-error' => $errors->has('or_number')])
                                            >
                                            @error('or_number')
                                                <p class="reo-error-text">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div>
                                            <label for="workspace_or_file" class="reo-label">Receipt Image or PDF (Max 25 MB)</label>
                                            <input
                                                id="workspace_or_file"
                                                name="or_file"
                                                type="file"
                                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                                class="reo-input !py-2 text-xs"
                                            >
                                            @error('or_file')
                                                <p class="reo-error-text">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <button type="submit" :disabled="submittingOr" class="reo-btn reo-btn-primary reo-btn-sm w-full min-h-[44px]">
                                            <span x-show="submittingOr" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span x-text="submittingOr ? @js($isIncompleteStatus ? 'Saving OR...' : 'Submitting OR...') : @js($isIncompleteStatus ? 'Save Official Receipt' : 'Submit Official Receipt')">
                                                {{ $isIncompleteStatus ? 'Save Official Receipt' : 'Submit Official Receipt' }}
                                            </span>
                                        </button>

                                        @if ($isIncompleteStatus)
                                            <p class="text-[11px] text-ink-muted leading-relaxed">
                                                Saves your OR into this revision draft. Click &lsquo;Resubmit Intake Corrections&rsquo; below once all requested items are ready.
                                            </p>
                                        @endif
                                    </form>
                                </div>
                            @endif

                            {{-- 4. Inline CV Classification Correction Card --}}
                            @if ($canCorrectCv || $protocol->cv_status === 'invalid')
                                <div id="cv-panel" class="pt-4 border-t border-hairline-subtle space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Correct Project Classification</h3>
                                        <x-ui.status-badge :status="$protocol->cv_status ?: 'invalid'" />
                                    </div>

                                    <form
                                        method="POST"
                                        action="{{ route('researcher.protocols.cv.correct', $protocol) }}"
                                        x-data="{
                                            categories: @js($categoriesJson),
                                            projectType: @js(old('project_type', $protocol->project_type)),
                                            categoryId: @js((string) old('research_category_id', $protocol->research_category_id)),
                                            submittingCv: false,
                                            get filteredCats() {
                                                return this.projectType
                                                    ? this.categories.filter((c) => c.classification === this.projectType)
                                                    : this.categories;
                                            },
                                            get activeCat() {
                                                return this.categories.find((c) => String(c.id) === String(this.categoryId)) || null;
                                            }
                                        }"
                                        @submit="submittingCv = true"
                                        class="space-y-3"
                                    >
                                        @csrf

                                        @if (filled($protocol->cv_remarks))
                                            <div class="rounded-xl bg-amber-50/80 p-3 text-xs text-ink-secondary">
                                                <strong class="font-bold text-status-triage uppercase tracking-wider block mb-0.5">Secretariat Remarks</strong>
                                                {{ $protocol->cv_remarks }}
                                            </div>
                                        @endif

                                        <div>
                                            <label for="cv_project_type" class="reo-label">Project Classification *</label>
                                            <select
                                                id="cv_project_type"
                                                name="project_type"
                                                x-model="projectType"
                                                @change="if (activeCat && activeCat.classification !== projectType) categoryId = ''"
                                                class="reo-select"
                                            >
                                                @foreach ($classifications as $classification)
                                                    <option value="{{ $classification }}">{{ $classification }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div>
                                            <label for="cv_category_id" class="reo-label">Research Category *</label>
                                            <select
                                                id="cv_category_id"
                                                name="research_category_id"
                                                x-model="categoryId"
                                                @change="if (activeCat) projectType = activeCat.classification"
                                                required
                                                class="reo-select"
                                            >
                                                <option value="">Select category</option>
                                                <template x-for="cat in filteredCats" :key="cat.id">
                                                    <option
                                                        :value="String(cat.id)"
                                                        x-text="cat.name + ' (₱' + Number(cat.fee).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ')'"
                                                    ></option>
                                                </template>
                                            </select>
                                            @error('research_category_id')
                                                <p class="reo-error-text">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <div
                                            x-show="projectType === 'Course Requirement' || activeCat?.classification === 'Course Requirement'"
                                            x-cloak
                                            x-transition.opacity.duration.150ms
                                        >
                                            <label for="cv_adviser_name" class="reo-label">Adviser Name *</label>
                                            <input
                                                id="cv_adviser_name"
                                                name="adviser_name"
                                                type="text"
                                                value="{{ old('adviser_name', $protocol->adviser_name) }}"
                                                :required="projectType === 'Course Requirement' || activeCat?.classification === 'Course Requirement'"
                                                class="reo-input"
                                            >
                                            @error('adviser_name')
                                                <p class="reo-error-text">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <button type="submit" :disabled="submittingCv" class="reo-btn reo-btn-primary reo-btn-sm w-full min-h-[44px]">
                                            <span x-show="submittingCv" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span x-text="submittingCv ? 'Updating classification...' : 'Save Classification Correction'">Save Classification Correction</span>
                                        </button>
                                    </form>
                                </div>
                            @endif

                            {{-- 5. Offline-Safe Delta File Uploader --}}
                            @if ($canUpload)
                                <div id="delta-upload-panel" class="pt-4 border-t border-hairline-subtle space-y-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <div>
                                            <h3 class="text-sm font-bold text-ink">Upload Missing or Revised Files</h3>
                                            <p class="text-[11px] text-ink-muted">Upload only changed files; others stay intact.</p>
                                        </div>
                                        <span
                                            class="reo-status !text-[10px]"
                                            :class="isOnline ? 'reo-status-approved' : 'reo-status-action'"
                                            x-text="isOnline ? 'Online' : 'Offline'"
                                        ></span>
                                    </div>

                                    {{-- Compact Quota Bar --}}
                                    <div class="space-y-1">
                                        <div class="flex items-center justify-between text-[11px] reo-tabular">
                                            <span class="font-medium text-ink-secondary" x-text="syncStatusLabel"></span>
                                            <span class="text-ink-muted">
                                                <span x-text="totalMbFormatted + ' / ' + maxTotalFormatted"></span>
                                                &middot;
                                                <span x-text="totalFilesCount + '/' + limits.maxFiles"></span>
                                            </span>
                                        </div>
                                        <div class="reo-progress-track">
                                            <div
                                                class="reo-progress-fill"
                                                :class="quotaPercent >= 90 ? 'reo-progress-fill-danger' : 'reo-progress-fill-success'"
                                                :style="'--progress: ' + Math.min(1, quotaPercent / 100)"
                                            ></div>
                                        </div>
                                    </div>

                                    {{-- Working Revision Draft Files --}}
                                    <div x-show="draftList.length > 0" x-cloak x-transition.opacity.duration.150ms class="space-y-1.5">
                                        <span class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">
                                            Working Draft Files (<span class="reo-tabular" x-text="draftList.length"></span>)
                                        </span>
                                        <div class="divide-y divide-hairline-subtle rounded-xl bg-surface-muted/70 overflow-hidden">
                                            <template x-for="doc in draftList" :key="doc.id">
                                                <div class="px-3 py-2 flex items-center justify-between gap-2 text-xs">
                                                    <div class="min-w-0 flex-1">
                                                        <button
                                                            type="button"
                                                            @click="focusDocument(doc.id, false)"
                                                            class="font-semibold text-ink hover:text-crimson truncate block text-left w-full transition-colors duration-150"
                                                            :title="doc.original_filename"
                                                            x-text="doc.slot_label + ': ' + doc.original_filename"
                                                        ></button>
                                                        <span class="text-[11px] text-ink-muted reo-tabular" x-text="'v' + doc.version + ' · ' + formatBytes(doc.size_bytes)"></span>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        @click="deleteDraftDocument(doc)"
                                                        :disabled="deletingDocId === doc.id"
                                                        class="text-xs font-semibold text-status-action hover:underline shrink-0 py-1"
                                                    >
                                                        <span x-text="deletingDocId === doc.id ? 'Removing...' : 'Remove'"></span>
                                                    </button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Requirement Slot Selector + File Trigger (Official Receipt excluded — handled exclusively by the OR card above) --}}
                                    <div
                                        x-data="{ selectedReqId: @js((string) ($stillMissingNonOrRequirements->first()?->id ?? $uploadableRequirements->first()?->id ?? '')) }"
                                        class="space-y-2.5"
                                    >
                                        <div>
                                            <label for="delta_requirement_select" class="reo-label">Requirement Slot</label>
                                            <select id="delta_requirement_select" x-model="selectedReqId" class="reo-select">
                                                @foreach ($uploadableRequirements as $req)
                                                    @php
                                                        $slotSuffix = '';
                                                        if ($isIncompleteStatus && in_array((int) $req->id, $stillMissingRequirementIds, true)) {
                                                            $slotSuffix = ' [Missing]';
                                                        } elseif ($isIncompleteStatus && in_array((int) $req->id, $resolvedMissingRequirementIds, true)) {
                                                            $slotSuffix = ' [Resolved — Ready to Resubmit]';
                                                        }
                                                    @endphp
                                                    <option value="{{ $req->id }}">
                                                        {{ $req->name }} ({{ $req->file_type }}){{ $slotSuffix }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <input
                                                type="file"
                                                id="delta_slot_file_input"
                                                class="sr-only"
                                                :accept="acceptStringFor(findRequirement(selectedReqId))"
                                                @change="uploadForRequirement(findRequirement(selectedReqId), $event)"
                                            >
                                            <label for="delta_slot_file_input" class="reo-btn reo-btn-secondary reo-btn-sm w-full min-h-[44px]">
                                                Select &amp; Upload File
                                            </label>
                                        </div>
                                        <p x-show="slotErrors['req-' + selectedReqId]" x-cloak class="reo-error-text" x-text="slotErrors['req-' + selectedReqId]"></p>
                                    </div>

                                    {{-- Active Upload Queue Progress --}}
                                    <div x-show="files.length > 0" x-cloak x-transition.opacity.duration.150ms class="space-y-2">
                                        <div class="flex items-center justify-between">
                                            <span class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Upload Queue</span>
                                            <button type="button" x-show="errorCount > 0" @click="retryAllFailed()" class="text-xs font-semibold text-crimson hover:underline">Retry Failed</button>
                                        </div>
                                        <template x-for="f in files" :key="f.id">
                                            <div class="rounded-lg bg-surface-muted/75 px-3 py-2 space-y-1.5 text-xs">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="font-semibold text-ink truncate" :title="f.originalFilename" x-text="f.originalFilename"></span>
                                                    <div class="flex items-center gap-2 shrink-0">
                                                        <span x-show="f.attachedDocumentId" class="reo-status reo-status-approved !text-[10px]">Attached</span>
                                                        <span x-show="!f.attachedDocumentId && f.status === 'uploading'" class="reo-status reo-status-assigned !text-[10px]" x-text="f.progressPct + '%'"></span>
                                                        <span x-show="f.status === 'paused_offline'" class="reo-status reo-status-triage !text-[10px]">Paused</span>
                                                        <span x-show="f.status === 'error'" class="reo-status reo-status-action !text-[10px]">Failed</span>
                                                        <button type="button" x-show="f.status === 'error' || f.status === 'paused_offline' || (f.status === 'uploaded' && !f.attachedDocumentId)" @click="retryFile(f.id)" class="text-[11px] font-semibold text-crimson hover:underline">Retry</button>
                                                        <button type="button" x-show="!f.attachedDocumentId" @click="removeFile(f.id)" class="text-[11px] font-semibold text-status-action hover:underline">Cancel</button>
                                                    </div>
                                                </div>
                                                <div class="reo-progress-track">
                                                    <div
                                                        class="reo-progress-fill"
                                                        :class="{
                                                            'reo-progress-fill-success': f.attachedDocumentId,
                                                            'reo-progress-fill-warning': f.status === 'paused_offline',
                                                            'reo-progress-fill-danger': f.status === 'error'
                                                        }"
                                                        :style="'--progress: ' + (Math.max(0, Math.min(100, Number(f.progressPct) || 0)) / 100)"
                                                    ></div>
                                                </div>
                                                <p x-show="f.errorMessage" x-cloak class="text-[11px] text-status-action font-medium" x-text="f.errorMessage"></p>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            @endif

                            {{-- 6. Submit Revision / Resubmit Intake Corrections Bar --}}
                            @if ($canSubmitRevision)
                                <div id="submit-revision-panel" class="pt-4 border-t border-hairline-subtle space-y-3">
                                    <div>
                                        <h3 class="text-sm font-bold text-crimson">
                                            {{ $protocol->status->value === 'incomplete' ? 'Resubmit Intake Corrections' : 'Submit Revision Package' }}
                                        </h3>
                                        <p class="text-[11px] text-ink-muted">Response notes auto-save locally until submitted.</p>
                                    </div>

                                    <div>
                                        <label for="researcher_revision_notes" class="reo-label">Summary of Changes</label>
                                        <textarea
                                            id="researcher_revision_notes"
                                            x-model="notes"
                                            rows="3"
                                            placeholder="Describe the modifications made to address Secretariat or reviewer comments..."
                                            class="reo-textarea"
                                        ></textarea>
                                    </div>

                                    <div
                                        x-show="submitError"
                                        x-cloak
                                        x-transition.opacity.duration.150ms
                                        role="alert"
                                        class="rounded-xl bg-rose-50/85 px-3 py-2.5 text-xs font-semibold text-status-action"
                                        x-text="submitError"
                                    ></div>

                                    <button
                                        type="button"
                                        @click="submitRevision()"
                                        :disabled="!canSubmitRevision || submitting"
                                        class="reo-btn reo-btn-primary w-full min-h-[44px] transition-colors duration-150"
                                    >
                                        <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                        <span x-text="submitting ? 'Submitting...' : (pendingCount > 0 ? 'Waiting for file uploads...' : @js($protocol->status->value === 'incomplete' ? 'Resubmit Intake Corrections' : 'Submit Revision for Pre-Check'))"></span>
                                    </button>
                                </div>
                            @endif
                        </div>

                        {{-- TAB 2: OVERVIEW, OFFICE CLAIMING & OFFICIAL RECOMMENDATION LETTERS --}}
                        <div
                            x-show="activeRailTab === 'letters'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-4"
                        >
                            {{-- Dignified Office Claiming Card for Approved Ethics Clearance (No Online Certificate Downloads) --}}
                            @if (! empty($clearanceClaimNotice))
                                <section
                                    id="clearance-claim-notice"
                                    aria-labelledby="clearance-claim-heading"
                                    class="rounded-xl bg-emerald-50/85 p-4 space-y-3 text-xs"
                                >
                                    <div class="flex flex-wrap items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <h3 id="clearance-claim-heading" class="text-sm font-bold text-ink leading-snug">
                                                Ethics Clearance Approved — Office Claiming Required
                                            </h3>
                                            <p class="text-[11px] text-ink-secondary mt-0.5">
                                                {{ $clearanceClaimNotice['certificate_title'] ?? 'Ethics Clearance Certificate' }}
                                            </p>
                                        </div>
                                        <span class="reo-status {{ ! empty($clearanceClaimNotice['is_ready']) ? 'reo-status-approved' : 'reo-status-triage' }} !text-[10px] shrink-0">
                                            {{ ! empty($clearanceClaimNotice['is_ready']) ? 'Ready for Claiming' : 'Being Prepared' }}
                                        </span>
                                    </div>

                                    <dl class="space-y-2.5 pt-2 border-t border-emerald-200/70">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <dt class="text-[11px] font-semibold text-ink-muted">REO Clearance Code</dt>
                                            <dd>
                                                <span class="reo-code !text-crimson !bg-surface-card">{{ $clearanceClaimNotice['reoc_code'] }}</span>
                                            </dd>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <dt class="text-[11px] font-semibold text-ink-muted">Validity Period</dt>
                                            <dd class="font-semibold text-ink reo-tabular text-right">
                                                @if (! empty($clearanceClaimNotice['approved_at']) && ! empty($clearanceClaimNotice['expires_at']))
                                                    {{ $clearanceClaimNotice['approved_at']->format('M d, Y') }} &ndash; {{ $clearanceClaimNotice['expires_at']->format('M d, Y') }}
                                                @else
                                                    Pending final date confirmation
                                                @endif
                                            </dd>
                                        </div>

                                        <div class="pt-2 border-t border-emerald-200/60 space-y-0.5">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-status-approved">Scheduled Pickup</dt>
                                            <dd class="font-semibold text-ink reo-tabular">
                                                @if (! empty($clearanceClaimNotice['pickup_appointment']))
                                                    {{ $clearanceClaimNotice['pickup_appointment']['formatted_date'] }}
                                                    @if (! empty($clearanceClaimNotice['pickup_appointment']['formatted_time']))
                                                        &middot; {{ $clearanceClaimNotice['pickup_appointment']['formatted_time'] }}
                                                    @endif
                                                    @if (! empty($clearanceClaimNotice['pickup_appointment']['notes']))
                                                        <span class="block font-normal text-ink-secondary mt-0.5">{{ $clearanceClaimNotice['pickup_appointment']['notes'] }}</span>
                                                    @endif
                                                @else
                                                    Available for physical claiming during REO office hours once finalized.
                                                @endif
                                            </dd>
                                        </div>

                                        <div class="pt-2 border-t border-emerald-200/60 space-y-1">
                                            <dt class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">REO Office Location &amp; Hours</dt>
                                            <dd class="text-ink-secondary leading-relaxed">
                                                <span class="font-semibold text-ink block">{{ $clearanceClaimNotice['office_location'] }}</span>
                                                <span class="reo-tabular block mt-0.5">{{ $clearanceClaimNotice['office_hours'] }}</span>
                                            </dd>
                                        </div>
                                    </dl>

                                    <div class="rounded-lg bg-surface-card/90 p-3 text-[11px] text-ink-secondary leading-relaxed">
                                        <strong class="text-ink">In-Person Release Only:</strong> Official signed and sealed Ethics Clearance Certificates and Cover Letters are not downloadable online. Please visit the WMSU Research Ethics Office in person and bring a <strong>valid institutional or government-issued ID</strong> to claim your documents.
                                    </div>
                                </section>
                            @endif

                            {{-- Concise Protocol Overview Summary --}}
                            <div class="rounded-xl bg-surface-muted/75 p-3.5 space-y-2 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold uppercase tracking-wider text-ink-muted">Protocol Overview</span>
                                    <x-ui.status-badge :status="$protocol->status" />
                                </div>
                                <dl class="grid grid-cols-2 gap-x-3 gap-y-2 pt-1">
                                    <div>
                                        <dt class="text-[11px] text-ink-muted">Review Track</dt>
                                        <dd class="font-semibold text-ink">{{ $protocol->review_type->label() }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[11px] text-ink-muted">Research Type</dt>
                                        <dd class="font-semibold text-ink">{{ $protocol->research_type }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[11px] text-ink-muted">OR Number</dt>
                                        <dd class="font-semibold text-ink reo-tabular">{{ $protocol->or_number ?: 'Pending' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-[11px] text-ink-muted">Revision Round</dt>
                                        <dd class="font-semibold text-ink reo-tabular">Round {{ (int) $protocol->current_revision_round }}</dd>
                                    </div>
                                </dl>
                                @if ($protocol->approved_at && $protocol->expires_at)
                                    <div class="pt-2 border-t border-hairline-subtle text-status-approved font-semibold reo-tabular">
                                        Clearance valid {{ $protocol->approved_at->format('M d, Y') }} &ndash; {{ $protocol->expires_at->format('M d, Y') }}
                                    </div>
                                @endif
                            </div>

                            {{-- Official Recommendation Letters ONLY (Certificates & Cover Letters are strictly office-claimed) --}}
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-ink-secondary">Official Recommendation Letters</h3>
                                    <span class="text-xs text-ink-muted reo-tabular">{{ $officialLetters->count() }}</span>
                                </div>

                                @if ($officialLetters->isEmpty())
                                    <p class="text-xs text-ink-muted rounded-xl bg-surface-muted/55 p-4 text-center leading-relaxed">
                                        Official Result of Review / Recommendation Letters issued during ethics review will appear here. Signed Ethics Clearance Certificates and Cover Letters are released physically at the REO office.
                                    </p>
                                @else
                                    <div class="divide-y divide-hairline-subtle rounded-xl bg-surface-muted/65 overflow-hidden">
                                        @foreach ($officialLetters as $letter)
                                            @if ($letter->role_scope === \App\Enums\DocumentScope::RecommendationLetter)
                                                <div class="p-3.5 space-y-2.5 text-xs">
                                                    <div class="flex items-start gap-2.5 min-w-0">
                                                        <span class="reo-doc-badge reo-doc-pdf shrink-0 mt-0.5">{{ strtoupper($letter->extension) }}</span>
                                                        <div class="min-w-0 flex-1">
                                                            <p class="font-semibold text-ink break-words" title="{{ $letter->role_scope->label() }}">
                                                                {{ $letter->role_scope->label() }}
                                                            </p>
                                                            <p class="text-[11px] text-ink-muted truncate reo-tabular" title="{{ $letter->original_filename }}">
                                                                {{ $letter->original_filename }} &middot; {{ $letter->created_at?->format('M d, Y') }}
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div class="flex items-center gap-2">
                                                        <button
                                                            type="button"
                                                            @click="focusDocument({{ $letter->id }}, false)"
                                                            class="reo-btn reo-btn-secondary reo-btn-sm flex-1 !min-h-[38px]"
                                                        >
                                                            Preview
                                                        </button>
                                                        <a
                                                            href="{{ route('documents.serve', ['document' => $letter->id, 'download' => 1]) }}"
                                                            target="_blank"
                                                            rel="noopener"
                                                            class="reo-btn reo-btn-primary reo-btn-sm flex-1 !min-h-[38px]"
                                                        >
                                                            Download
                                                        </a>
                                                    </div>
                                                </div>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- TAB 3: TIMELINE (Feedbacks, Revision Rounds, Appointments) --}}
                        <div
                            x-show="activeRailTab === 'timeline'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-3.5"
                        >
                            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter protocol timeline">
                                <button
                                    type="button"
                                    @click="timelineFilter = 'all'"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors duration-150"
                                    :class="timelineFilter === 'all' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                >
                                    All (<span class="reo-tabular">{{ $timelineItems->count() }}</span>)
                                </button>
                                <button
                                    type="button"
                                    @click="timelineFilter = 'feedback'"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors duration-150"
                                    :class="timelineFilter === 'feedback' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                >
                                    Notices (<span class="reo-tabular">{{ $feedbackTimelineCount }}</span>)
                                </button>
                                <button
                                    type="button"
                                    @click="timelineFilter = 'rounds'"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors duration-150"
                                    :class="timelineFilter === 'rounds' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                >
                                    Rounds &amp; Dates (<span class="reo-tabular">{{ $roundsTimelineCount }}</span>)
                                </button>
                            </div>

                            @if ($timelineItems->isEmpty())
                                <p class="text-xs text-ink-muted py-4 text-center">No notices or revision events recorded yet.</p>
                            @else
                                <div class="divide-y divide-hairline-subtle">
                                    @foreach ($timelineItems as $item)
                                        <div
                                            x-show="timelineFilter === 'all' || timelineFilter === '{{ $item['group'] }}'"
                                            class="py-3 space-y-1 text-xs"
                                        >
                                            <div class="flex items-center justify-between gap-2">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="reo-status {{ $item['tone'] }} !text-[10px]">{{ $item['kind'] }}</span>
                                                    @if (! empty($item['is_resolved']))
                                                        <span class="reo-status reo-status-approved !text-[10px]">Resolved</span>
                                                    @endif
                                                </div>
                                                <span class="text-[11px] text-ink-muted reo-tabular truncate">{{ $item['meta'] }}</span>
                                            </div>
                                            <p class="font-semibold text-ink break-words leading-snug">{{ $item['title'] }}</p>
                                            @if ($item['body'] !== '')
                                                <p class="text-ink-secondary whitespace-pre-line break-words leading-relaxed">{{ $item['body'] }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>

                                @if ($feedbackTimelineCount === 0)
                                    <p x-show="timelineFilter === 'feedback'" x-cloak class="text-xs text-ink-muted py-4 text-center">
                                        No Secretariat or Committee notices yet.
                                    </p>
                                @endif
                                @if ($roundsTimelineCount === 0)
                                    <p x-show="timelineFilter === 'rounds'" x-cloak class="text-xs text-ink-muted py-4 text-center">
                                        No revision rounds or appointments logged yet.
                                    </p>
                                @endif
                            @endif
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>
</x-layouts.app>
