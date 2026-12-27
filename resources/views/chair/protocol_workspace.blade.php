@php
    use App\Enums\ReviewType;

    $initialAiReview = $protocol->ai_suggested_review_type && $protocol->ai_suggested_review_type !== ReviewType::Unassigned
        ? [
            'review_type' => $protocol->ai_suggested_review_type->value,
            'label' => $protocol->ai_suggested_review_type->label(),
            'confidence' => $protocol->ai_confidence !== null ? (float) $protocol->ai_confidence : null,
            'reasoning' => $protocol->ai_reasoning,
        ]
        : null;

    $defaultClassifyType = $protocol->review_type !== ReviewType::Unassigned
        ? $protocol->review_type->value
        : ($initialAiReview['review_type'] ?? ReviewType::Expedited->value);

    $isApproved = $protocol->status->value === 'approved';
    $isReadyForDecision = $protocol->status->value === 'ready_for_chair_decision';
    $allReviewersApproved = (bool) ($allReviewersApproved ?? ($recommendationLetterForm['all_reviewers_approved'] ?? false));
    $recLetterAlreadyIssuedForRound = (bool) ($recLetterAlreadyIssuedForRound ?? ($recommendationLetterForm['already_issued_for_round'] ?? false));
    $hasExistingCertificate = ! empty($certificateStudio['existing_certificates']);
    $hasExistingRecLetters = ! empty($recommendationLetterForm['existing_letters']);

    $highlightLetters = in_array($protocol->status->value, ['approved', 'waiting_for_revision'], true);
    $hasCertErrors = $errors->hasAny(['reoc_code', 'study_title', 'researcher_names', 'approved_at', 'expires_at', 'signatory_name', 'signatory_title']);
    $hasRecErrors = $errors->hasAny(['title', 'review_type', 'num_sets', 'envelope_type', 'extra_notes', 'deadline']);

    $requestedTab = (string) request('tab', '');
    $validRailTabs = ['decision', 'evaluations', 'letters', 'timeline'];

    $defaultRailTab = match (true) {
        in_array($requestedTab, $validRailTabs, true) => $requestedTab,
        $hasCertErrors || $hasRecErrors || $isApproved => 'letters',
        $canClassify || $canIssueVerdict => 'decision',
        ! empty($reviewerEvaluations) => 'evaluations',
        default => 'decision',
    };

    $defaultLetterSubTab = ($hasCertErrors || $isApproved || ($isReadyForDecision && $allReviewersApproved && ! $hasRecErrors))
        ? 'certificate'
        : 'recommendation';

    // Unified chronological timeline
    $timelineItems = collect();

    foreach ($feedbacks as $fb) {
        $timelineItems->push([
            'key' => 'fb-' . $fb->id,
            'group' => 'feedback',
            'kind' => ucwords(str_replace('_', ' ', $fb->category ?? 'Notice')),
            'tone' => 'reo-status-triage',
            'title' => $fb->author?->full_name ?? 'Committee',
            'body' => (string) $fb->message,
            'meta' => $fb->created_at?->format('M d, Y · g:i A') ?? '',
            'sort_ts' => $fb->created_at?->timestamp ?? 0,
        ]);
    }

    foreach ($revisions as $rev) {
        $notes = collect([
            $rev->researcher_notes ? 'Researcher: ' . $rev->researcher_notes : null,
            $rev->secretariat_notes ? 'Secretariat: ' . $rev->secretariat_notes : null,
        ])->filter()->implode("\n");

        $timelineItems->push([
            'key' => 'rev-' . $rev->id,
            'group' => 'feedback',
            'kind' => $rev->status->label(),
            'tone' => 'reo-status-review',
            'title' => $rev->round_number === 0 ? 'Initial Submission (Round 0)' : "Revision Round {$rev->round_number}",
            'body' => $notes,
            'meta' => ($rev->submitted_at ?? $rev->created_at)?->format('M d, Y · g:i A') ?? 'Draft',
            'sort_ts' => ($rev->submitted_at ?? $rev->created_at)?->timestamp ?? 0,
        ]);
    }

    foreach ($appointments as $appt) {
        $timelineItems->push([
            'key' => 'appt-' . $appt->id,
            'group' => 'audit',
            'kind' => ucfirst((string) $appt->status),
            'tone' => $appt->status === 'completed' ? 'reo-status-approved' : 'reo-status-triage',
            'title' => 'Appointment: ' . $appt->stage . ($appt->appointment_date ? ' (' . $appt->appointment_date->format('M d, Y') . ')' : ''),
            'body' => (string) ($appt->notes ?? ''),
            'meta' => $appt->appointment_date?->format('M d, Y') ?? '',
            'sort_ts' => ($appt->appointment_date ?? $appt->created_at)?->timestamp ?? 0,
        ]);
    }

    foreach ($auditLogs as $log) {
        $timelineItems->push([
            'key' => 'log-' . $log->id,
            'group' => 'audit',
            'kind' => 'Audit',
            'tone' => 'reo-status-neutral',
            'title' => (string) $log->action,
            'body' => (string) ($log->description ?? ''),
            'meta' => ($log->actor?->full_name ?? 'System') . ($log->created_at ? ' · ' . $log->created_at->format('M d, Y · g:i A') : ''),
            'sort_ts' => $log->created_at?->timestamp ?? 0,
        ]);
    }

    $timelineItems = $timelineItems->sortByDesc('sort_ts')->values();
    $feedbackTimelineCount = $timelineItems->where('group', 'feedback')->count();
    $auditTimelineCount = $timelineItems->where('group', 'audit')->count();
@endphp

<x-layouts.app
    title="Chair Deliberation: {{ $protocol->display_code }}"
    subtitle="{{ $protocol->study_title }}"
>
    <x-slot:actions>
        <a href="{{ route('chair.desk', ['tab' => $protocol->status->value]) }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            <span class="hidden sm:inline">Signatory Desk</span>
            <span class="sm:hidden">Desk</span>
        </a>
    </x-slot:actions>

    <style>
        #chair-rail-letters .reo-card {
            box-shadow: none;
            background-color: transparent;
            border-radius: 0;
        }
        #chair-rail-letters .reo-card-header {
            padding: 0 0 0.75rem 0;
            background-color: transparent;
        }
        #chair-rail-letters .reo-card-body {
            padding: 0.75rem 0 0 0;
        }
        #chair-rail-letters .grid {
            grid-template-columns: minmax(0, 1fr);
        }
        #chair-rail-letters .grid > * {
            grid-column: span 1 / span 1;
        }
    </style>

    <script>
        window.reoChairWorkspace = function (config) {
            return {
                activeRailTab: config.defaultRailTab || 'decision',
                letterSubTab: config.defaultLetterSubTab || 'recommendation',
                timelineFilter: 'all',

                // Classification & AI
                classifyType: config.defaultClassifyType || 'expedited',
                classifyNotes: config.initialClassifyNotes || '',
                classifying: false,
                classifyError: '',
                aiReview: config.initialAiReview || null,
                aiLoading: false,

                // Letters sub-disclosure when unanimously approved or already approved
                showRecLetterOverride: false,
                openApprovedRecArchive: false,

                // Chair Synthesis Notes (AJAX Save)
                synthesisNotes: config.initialSynthesis || '',
                savingSynthesis: false,
                synthesisSavedAt: null,
                synthesisDirty: false,

                // Final Verdict
                verdictDecision: 'approved',
                verdictRemarks: '',
                revisionDeadline: '',

                csrfToken() {
                    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                },

                focusDocument(docId) {
                    window.dispatchEvent(new CustomEvent('reo:focus-document', {
                        detail: { protocolId: config.protocolId, documentId: docId },
                    }));
                },

                openCertificateStudio() {
                    this.activeRailTab = 'letters';
                    this.letterSubTab = 'certificate';
                    this.$nextTick(() => {
                        document.getElementById('panel-certificate-studio')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    });
                },

                async runAiReviewType() {
                    if (this.aiLoading) return;
                    this.aiLoading = true;
                    const controller = new AbortController();
                    const timer = window.setTimeout(() => controller.abort(), 20000);
                    try {
                        const res = await fetch(config.aiReviewTypeUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            signal: controller.signal,
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.csrfToken(),
                            },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            window.reoToast?.('error', 'AI Assistant Unavailable', data.message || 'Unable to fetch AI recommendation.');
                            return;
                        }
                        const rt = data.suggested_review_type || data.review_type;
                        this.aiReview = {
                            review_type: rt,
                            label: data.label || rt,
                            confidence: data.confidence ?? null,
                            reasoning: data.reasoning || '',
                        };
                        if (['exempt', 'expedited', 'full_board'].includes(rt)) {
                            this.classifyType = rt;
                        }
                        window.reoToast?.('success', 'AI Recommendation Ready', `Suggested pathway: ${this.aiReview.label}`);
                    } catch (err) {
                        const msg = err?.name === 'AbortError'
                            ? 'AI recommendation timed out. You may still select and confirm the review pathway manually.'
                            : 'Could not reach AI classification endpoint.';
                        window.reoToast?.('error', 'AI Assistant Unavailable', msg);
                    } finally {
                        window.clearTimeout(timer);
                        this.aiLoading = false;
                    }
                },

                async submitClassification(formEl) {
                    if (this.classifying) return;
                    this.classifying = true;
                    this.classifyError = '';
                    const controller = new AbortController();
                    const timer = window.setTimeout(() => controller.abort(), 25000);
                    try {
                        const res = await fetch(formEl.action, {
                            method: 'POST',
                            credentials: 'same-origin',
                            signal: controller.signal,
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.csrfToken(),
                            },
                            body: JSON.stringify({
                                review_type: this.classifyType,
                                notes: this.classifyNotes.trim() || null,
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || data.ok === false) {
                            const firstValidation = data.errors ? Object.values(data.errors).flat()[0] : null;
                            const msg = firstValidation || data.message || 'Unable to confirm review classification.';
                            this.classifyError = msg;
                            window.reoToast?.('error', 'Classification Failed', msg);
                            return;
                        }
                        window.reoToast?.('success', 'Review Track Confirmed', data.message || 'Protocol review pathway saved.');
                        window.location.assign(data.redirect_url || window.location.href);
                    } catch (err) {
                        const msg = err?.name === 'AbortError'
                            ? 'Classification request timed out. Please check your connection and try again.'
                            : 'Network error while saving review classification. Please try again.';
                        this.classifyError = msg;
                        window.reoToast?.('error', 'Connection Error', msg);
                    } finally {
                        window.clearTimeout(timer);
                        this.classifying = false;
                    }
                },

                async saveSynthesis() {
                    this.savingSynthesis = true;
                    try {
                        const res = await fetch(config.saveSynthesisUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.csrfToken(),
                            },
                            body: JSON.stringify({
                                chair_synthesis_notes: this.synthesisNotes,
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok || data.ok === false) {
                            window.reoToast?.('error', 'Save Failed', data.message || 'Unable to save synthesis notes.');
                            return;
                        }
                        this.synthesisDirty = false;
                        this.synthesisSavedAt = new Date().toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
                        window.reoToast?.('success', 'Synthesis Saved', data.message || 'Chair deliberation notes saved.');
                    } catch {
                        window.reoToast?.('error', 'Connection Error', 'Network error while saving synthesis notes.');
                    } finally {
                        this.savingSynthesis = false;
                    }
                },

                async submitVerdict(formEl) {
                    if (['modifications_required', 'disapproved'].includes(this.verdictDecision)) {
                        const combined = (this.synthesisNotes.trim() + this.verdictRemarks.trim()).trim();
                        if (!combined) {
                            window.reoToast?.('error', 'Remarks Required', 'Written synthesis notes or verdict remarks are required for Modifications Required or Disapproved verdicts.');
                            return;
                        }
                    }

                    const labels = {
                        approved: { title: 'Confirm Final Approval Verdict', btn: 'Approve Protocol', variant: 'success' },
                        modifications_required: { title: 'Issue Modifications Required Verdict', btn: 'Request Modifications', variant: 'primary' },
                        disapproved: { title: 'Confirm Protocol Disapproval', btn: 'Disapprove Protocol', variant: 'danger' },
                    };
                    const meta = labels[this.verdictDecision] || labels.approved;

                    const ok = await window.reoConfirm?.({
                        title: meta.title,
                        message: `Record "${this.verdictDecision.replace('_', ' ').toUpperCase()}" as the official Committee Chair ethical verdict for ${config.displayCode}?`,
                        confirmText: meta.btn,
                        variant: meta.variant,
                    });
                    if (ok !== false) {
                        formEl.submit();
                    }
                },
            };
        };
    </script>

    <div
        x-data="reoChairWorkspace({
            protocolId: @js($protocol->id),
            displayCode: @js($protocol->display_code),
            defaultRailTab: @js($defaultRailTab),
            defaultLetterSubTab: @js($defaultLetterSubTab),
            defaultClassifyType: @js($defaultClassifyType),
            initialClassifyNotes: @js((string) old('notes', '')),
            initialAiReview: @js($initialAiReview),
            initialSynthesis: @js($chairSynthesisNotes),
            aiReviewTypeUrl: @js(route('committee.ai.review_type', $protocol)),
            saveSynthesisUrl: @js(route('chair.protocols.synthesis', $protocol)),
        })"
        class="space-y-4"
    >
        {{-- Compact Context Header Bar --}}
        <section class="reo-card px-4 sm:px-5 py-3.5">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <span class="reo-code">{{ $protocol->protocol_code ?: $protocol->display_code }}</span>
                        @if ($protocol->reoc_code)
                            <span class="reo-code !text-crimson !bg-crimson-50">REO: {{ $protocol->reoc_code }}</span>
                        @endif
                        <x-ui.status-badge :status="$protocol->status" />
                        <span class="text-xs font-semibold text-ink-secondary">{{ $protocol->review_type->label() }}</span>
                        @if ($protocol->current_revision_round > 0)
                            <span class="text-xs font-semibold text-ink-muted reo-tabular">&middot; Rev Round {{ $protocol->current_revision_round }}</span>
                        @endif
                    </div>

                    <h2 class="font-heading text-base sm:text-lg font-bold text-ink leading-snug break-words">
                        {{ $protocol->study_title }}
                    </h2>

                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                        <span class="font-medium text-ink-secondary">{{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}</span>
                        @if ($protocol->researcher?->resolved_college_name)
                            <span aria-hidden="true">&middot;</span>
                            <span>{{ $protocol->researcher->resolved_college_name }}</span>
                        @endif
                        <span aria-hidden="true">&middot;</span>
                        <span>{{ $protocol->project_type }} ({{ $protocol->category_name_snapshot }})</span>
                        @if ($protocol->chair_decision)
                            <span aria-hidden="true">&middot;</span>
                            <span class="font-semibold text-ink">Verdict: {{ ucwords(str_replace('_', ' ', $protocol->chair_decision)) }}</span>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    @if ($isApproved && ! $hasExistingCertificate)
                        <button
                            type="button"
                            @click="openCertificateStudio()"
                            class="reo-btn reo-btn-success reo-btn-sm min-h-[44px] transition-colors duration-150"
                        >
                            Issue Clearance Certificate
                        </button>
                    @endif

                    @if ($protocol->approved_at || $protocol->expires_at)
                        <div class="px-3.5 py-2 rounded-xl bg-emerald-50/75 text-xs reo-tabular shrink-0">
                            <span class="font-bold uppercase tracking-wider text-status-approved block text-[10px]">Clearance Validity</span>
                            <span class="text-ink font-semibold">
                                {{ $protocol->approved_at?->format('M d, Y') ?? 'Pending' }} &ndash; {{ $protocol->expires_at?->format('M d, Y') ?? 'Pending' }}
                            </span>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        {{-- Calm 2-Pane Chair Deliberation Studio --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:items-start">
            {{-- Left / Main Pane: Sticky Protocol Dossier Viewer --}}
            <div class="lg:col-span-7 xl:col-span-8 min-w-0 lg:sticky lg:top-[76px]">
                <x-ui.document-viewer
                    :protocol-id="$protocol->id"
                    :documents="$viewerDocuments"
                    :initial-document-id="$initialDocumentId ?? null"
                    :show-version-filter="true"
                    height-class="lg:h-[calc(100dvh-13.5rem)] lg:min-h-[600px]"
                />
            </div>

            {{-- Right Operational Rail: Natural Document Flow (No Nested Scrollbar Trap) --}}
            <aside class="lg:col-span-5 xl:col-span-4 min-w-0">
                <div class="reo-card overflow-hidden flex flex-col">
                    {{-- 4-Tab Segmented Switcher --}}
                    <div class="p-2.5 border-b border-hairline-subtle bg-surface-50 shrink-0">
                        <div class="reo-segmented grid-cols-2 sm:grid-cols-4" role="tablist" aria-label="Chair workspace panels">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'decision').toString()"
                                @click="activeRailTab = 'decision'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'decision' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Decision</span>
                                @if ($canClassify || $canIssueVerdict)
                                    <span class="w-1.5 h-1.5 rounded-full bg-crimson shrink-0" aria-hidden="true"></span>
                                @endif
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'evaluations').toString()"
                                @click="activeRailTab = 'evaluations'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'evaluations' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Evaluations</span>
                                <span class="reo-tabular text-[11px] opacity-80">({{ count($reviewerEvaluations) }})</span>
                            </button>

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'letters').toString()"
                                @click="activeRailTab = 'letters'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'letters' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Letters</span>
                                @if ($highlightLetters)
                                    <span class="w-1.5 h-1.5 rounded-full {{ $protocol->status->value === 'approved' ? 'bg-status-approved' : 'bg-status-triage' }} shrink-0" aria-hidden="true"></span>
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

                    {{-- Focused Active Panel Body (Expands Naturally with Main Page Scroll) --}}
                    <div class="p-4 sm:p-5">
                        {{-- TAB 1: DECISION (Classification OR Chair Synthesis + Final Ethical Verdict) --}}
                        <div
                            x-show="activeRailTab === 'decision'"
                            @if ($defaultRailTab !== 'decision') x-cloak @endif
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-5"
                        >
                            @if ($canClassify)
                                {{-- Review Track Classification Form --}}
                                <div class="space-y-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h3 class="text-sm font-bold text-crimson">Classify Review Pathway</h3>
                                            <p class="text-xs text-ink-muted mt-0.5">Select Exempt, Expedited, or Full Board Review.</p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="runAiReviewType()"
                                            :disabled="aiLoading"
                                            class="reo-btn reo-btn-secondary reo-btn-sm !min-h-[38px] text-xs transition-colors duration-150"
                                        >
                                            <span x-show="aiLoading" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span>AI Assist</span>
                                        </button>
                                    </div>

                                    {{-- AI Recommendation Callout --}}
                                    <div
                                        x-show="aiReview"
                                        x-cloak
                                        x-transition:enter="transition ease-out duration-150"
                                        x-transition:enter-start="opacity-0"
                                        x-transition:enter-end="opacity-100"
                                        class="p-3.5 rounded-xl bg-surface-muted/80 text-xs space-y-2"
                                    >
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="font-bold text-crimson" x-text="'AI Suggestion: ' + (aiReview?.label || '')"></span>
                                            <span x-show="aiReview?.confidence !== null" class="text-ink-muted reo-tabular" x-text="Math.round((aiReview?.confidence || 0) * (aiReview?.confidence <= 1 ? 100 : 1)) + '%'"></span>
                                        </div>
                                        <p class="text-ink-secondary leading-relaxed" x-text="aiReview?.reasoning"></p>
                                        <button
                                            type="button"
                                            @click="if (['exempt', 'expedited', 'full_board'].includes(aiReview?.review_type)) classifyType = aiReview.review_type"
                                            class="text-xs font-semibold text-crimson hover:underline"
                                        >
                                            Apply suggested pathway
                                        </button>
                                    </div>

                                    <div
                                        x-show="classifyError"
                                        x-cloak
                                        role="alert"
                                        class="p-3 rounded-xl bg-rose-50/85 text-xs font-medium text-status-action"
                                        x-text="classifyError"
                                    ></div>

                                    <form
                                        method="POST"
                                        action="{{ route('chair.protocols.classify', $protocol) }}"
                                        @submit.prevent="submitClassification($el)"
                                        class="space-y-3.5"
                                    >
                                        @csrf
                                        @php
                                            $pathwayDescriptions = [
                                                'exempt' => 'Minimal/zero human-subject risk. Fast-tracks directly to Chair Clearance Decision.',
                                                'expedited' => 'Minimal risk research assigned to REO ethics reviewers.',
                                                'full_board' => 'Greater than minimal risk or vulnerable populations requiring board deliberation.',
                                            ];
                                        @endphp
                                        <div class="space-y-2">
                                            @foreach ($reviewTypeOptions as $rt)
                                                <label
                                                    class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150"
                                                    :class="classifyType === '{{ $rt->value }}' ? 'bg-crimson-50/85 ring-1 ring-crimson/35' : 'bg-surface-muted/65 hover:bg-surface-muted'"
                                                >
                                                    <input
                                                        type="radio"
                                                        name="review_type"
                                                        value="{{ $rt->value }}"
                                                        x-model="classifyType"
                                                        class="mt-0.5 accent-crimson focus:ring-crimson"
                                                    >
                                                    <span class="text-xs space-y-0.5 min-w-0">
                                                        <span class="font-bold text-ink block">{{ $rt->label() }}</span>
                                                        <span class="text-ink-secondary block leading-relaxed">{{ $pathwayDescriptions[$rt->value] ?? '' }}</span>
                                                    </span>
                                                </label>
                                            @endforeach
                                        </div>

                                        <div>
                                            <label for="chair-classify-notes" class="reo-label">Classification Notes (Optional)</label>
                                            <input
                                                id="chair-classify-notes"
                                                type="text"
                                                name="notes"
                                                x-model="classifyNotes"
                                                placeholder="Guidance for Secretariat reviewer assignment or exemption rationale..."
                                                class="reo-input"
                                            >
                                        </div>

                                        <button
                                            type="submit"
                                            :disabled="classifying"
                                            class="reo-btn reo-btn-primary w-full min-h-[44px] transition-colors duration-150"
                                        >
                                            <span x-show="classifying" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span x-text="classifying ? 'Confirming Review Track...' : 'Confirm Review Track'">Confirm Review Track</span>
                                        </button>
                                    </form>
                                </div>
                            @else
                                {{-- Quiet Read-Only Confirmed Pathway Badge (Classify form hidden once classified) --}}
                                <div class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-surface-muted/70 text-xs">
                                    <span class="text-ink-muted font-semibold">Confirmed Pathway</span>
                                    <span class="reo-status reo-status-approved">{{ $protocol->review_type->label() }}</span>
                                </div>

                                {{-- Prominent Final Ethical Verdict Card RIGHT AT THE TOP when ReadyForChairDecision --}}
                                <div class="space-y-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Final Ethical Verdict</h3>
                                        <span class="reo-status !text-[10px] {{ $canIssueVerdict ? 'reo-status-triage' : 'reo-status-neutral' }}">
                                            {{ $canIssueVerdict ? 'Action Required' : ($protocol->chair_decision ? ucwords(str_replace('_', ' ', $protocol->chair_decision)) : 'Queued') }}
                                        </span>
                                    </div>

                                    @if ($canIssueVerdict)
                                        @if ($allReviewersApproved)
                                            <div class="p-3.5 rounded-xl bg-emerald-50/90 ring-1 ring-status-approved/25 text-xs text-ink-secondary space-y-1 leading-relaxed">
                                                <p class="font-bold text-status-approved">Unanimous Reviewer Recommendation: Approved</p>
                                                <p>All assigned reviewers recommended Approval — approve below to immediately unlock the Clearance Certificate Studio.</p>
                                            </div>
                                        @endif

                                        <form
                                            method="POST"
                                            action="{{ route('chair.protocols.verdict', $protocol) }}"
                                            @submit.prevent="submitVerdict($el)"
                                            class="space-y-3.5"
                                        >
                                            @csrf
                                            <input type="hidden" name="synthesis_notes" :value="synthesisNotes">

                                            <fieldset class="space-y-2">
                                                <legend class="sr-only">Final Ethical Determination</legend>

                                                <label
                                                    class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150"
                                                    :class="verdictDecision === 'approved' ? '{{ $allReviewersApproved ? 'bg-emerald-50 ring-2 ring-status-approved/45' : 'bg-emerald-50/85 ring-1 ring-status-approved/35' }}' : 'bg-surface-muted/65 hover:bg-surface-muted'"
                                                >
                                                    <input type="radio" name="decision" value="approved" x-model="verdictDecision" class="mt-0.5 accent-crimson focus:ring-crimson">
                                                    <span class="text-xs min-w-0">
                                                        <span class="font-bold text-status-approved block">
                                                            Approve Protocol
                                                            @if ($allReviewersApproved)
                                                                <span class="font-semibold text-[11px] text-ink-secondary ml-1">(Recommended by All Reviewers)</span>
                                                            @endif
                                                        </span>
                                                        <span class="text-ink-muted block mt-0.5">Grant ethical clearance and immediately open the Clearance Certificate Studio.</span>
                                                    </span>
                                                </label>

                                                <label class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150" :class="verdictDecision === 'modifications_required' ? 'bg-amber-50/85 ring-1 ring-status-triage/35' : 'bg-surface-muted/65 hover:bg-surface-muted'">
                                                    <input type="radio" name="decision" value="modifications_required" x-model="verdictDecision" class="mt-0.5 accent-crimson focus:ring-crimson">
                                                    <span class="text-xs min-w-0">
                                                        <span class="font-bold text-status-triage block">Modifications Required</span>
                                                        <span class="text-ink-muted block mt-0.5">Return protocol to researcher for delta revisions.</span>
                                                    </span>
                                                </label>

                                                <label class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150" :class="verdictDecision === 'disapproved' ? 'bg-rose-50/85 ring-1 ring-status-action/35' : 'bg-surface-muted/65 hover:bg-surface-muted'">
                                                    <input type="radio" name="decision" value="disapproved" x-model="verdictDecision" class="mt-0.5 accent-crimson focus:ring-crimson">
                                                    <span class="text-xs min-w-0">
                                                        <span class="font-bold text-status-action block">Disapproved</span>
                                                        <span class="text-ink-muted block mt-0.5">Close protocol with formal ethical rationale.</span>
                                                    </span>
                                                </label>
                                            </fieldset>

                                            <div
                                                x-show="verdictDecision === 'modifications_required'"
                                                x-cloak
                                                x-transition:enter="transition ease-out duration-150"
                                                x-transition:enter-start="opacity-0"
                                                x-transition:enter-end="opacity-100"
                                                class="space-y-3"
                                            >
                                                <div>
                                                    <label for="chair-verdict-deadline" class="reo-label">Revision Deadline (Optional)</label>
                                                    <input
                                                        id="chair-verdict-deadline"
                                                        type="date"
                                                        name="revision_deadline"
                                                        x-model="revisionDeadline"
                                                        min="{{ now()->toDateString() }}"
                                                        class="reo-input reo-tabular"
                                                    >
                                                </div>

                                                @if (! empty($recommendationLetterForm['can_generate']))
                                                    <div class="rounded-xl bg-amber-50/85 p-3.5 text-xs space-y-2">
                                                        <p class="font-bold text-ink">Send Recommendation Letter to Start Revision</p>
                                                        <p class="text-ink-secondary leading-relaxed">
                                                            Generate and send the official Result of Review PDF (pre-populated with compiled reviewer remarks) to move this protocol to <strong>Waiting for Revision</strong>.
                                                        </p>
                                                        <button
                                                            type="button"
                                                            @click="showRecLetterOverride = true; activeRailTab = 'letters'; letterSubTab = 'recommendation'"
                                                            class="reo-btn reo-btn-secondary reo-btn-sm w-full min-h-[40px] transition-colors duration-150"
                                                        >
                                                            Open Recommendation Letter Studio
                                                        </button>
                                                    </div>
                                                @endif
                                            </div>

                                            <div>
                                                <label for="chair-verdict-remarks" class="reo-label">
                                                    Verdict Remarks
                                                    <span x-show="verdictDecision !== 'approved'" class="text-status-action">(Required unless notes filled)</span>
                                                </label>
                                                <textarea
                                                    id="chair-verdict-remarks"
                                                    name="remarks"
                                                    rows="3"
                                                    x-model="verdictRemarks"
                                                    placeholder="Formal ethical decision remarks communicated to the researcher..."
                                                    class="reo-textarea"
                                                >{{ old('remarks') }}</textarea>
                                                @error('remarks')
                                                    <p class="reo-error-text">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <button
                                                type="submit"
                                                class="reo-btn w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                                :class="verdictDecision === 'approved' ? 'reo-btn-success' : (verdictDecision === 'disapproved' ? 'reo-btn-danger' : 'reo-btn-primary')"
                                                x-text="verdictDecision === 'approved' ? 'Approve Protocol & Unlock Certificate Studio' : (verdictDecision === 'disapproved' ? 'Record Disapproval Verdict' : 'Issue Modifications Required Verdict')"
                                            >
                                                Approve Protocol &amp; Unlock Certificate Studio
                                            </button>
                                        </form>
                                    @else
                                        <div class="p-3.5 rounded-xl bg-surface-muted/75 text-xs space-y-2.5">
                                            <p class="text-ink-secondary leading-relaxed">
                                                @if ($isApproved)
                                                    This protocol is <strong>Approved</strong>. Open the <strong>Letters</strong> tab to generate and seal the Ethics Clearance Certificate and Cover Letter.
                                                @elseif ($protocol->status->value === 'disapproved')
                                                    This protocol has a terminal verdict of <strong>Disapproved</strong>.
                                                @elseif ($protocol->status->value === 'waiting_for_revision')
                                                    Protocol is currently <strong>Waiting for Revision</strong>.
                                                    @if ($recLetterAlreadyIssuedForRound)
                                                        The Recommendation Letter for Round {{ (int) $protocol->current_revision_round }} has already been issued.
                                                    @else
                                                        You can issue the official Result of Review / Recommendation Letter in the <strong>Letters</strong> tab.
                                                    @endif
                                                @else
                                                    Verdict controls unlock once all assigned ethics reviewers finish evaluating this protocol.
                                                @endif
                                            </p>
                                            @if ($isApproved)
                                                <button
                                                    type="button"
                                                    @click="openCertificateStudio()"
                                                    class="reo-btn reo-btn-success reo-btn-sm w-full min-h-[44px] transition-colors duration-150"
                                                >
                                                    {{ $hasExistingCertificate ? 'View Clearance Certificate Studio' : 'Issue Clearance Certificate' }}
                                                </button>
                                            @elseif (! empty($recommendationLetterForm['can_generate']) && ! ($isReadyForDecision && $allReviewersApproved))
                                                <button
                                                    type="button"
                                                    @click="activeRailTab = 'letters'; letterSubTab = 'recommendation'"
                                                    class="reo-btn reo-btn-primary reo-btn-sm w-full min-h-[44px] !whitespace-normal text-center transition-colors duration-150"
                                                >
                                                    Send Recommendation Letter to Start Revision
                                                </button>
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                {{-- Editable Chair Synthesis Notes (AJAX Persist, synced with Verdict form above) --}}
                                <div class="pt-4 border-t border-hairline-subtle space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label for="chair-synthesis-textarea" class="reo-label mb-0">Chair Synthesis Notes</label>
                                        <span
                                            class="text-[11px] text-ink-muted reo-tabular"
                                            x-show="synthesisSavedAt"
                                            x-cloak
                                            x-transition.opacity.duration.150ms
                                            x-text="'Saved ' + synthesisSavedAt"
                                        ></span>
                                    </div>

                                    <textarea
                                        id="chair-synthesis-textarea"
                                        rows="4"
                                        x-model="synthesisNotes"
                                        @input="synthesisDirty = true"
                                        placeholder="Consolidate ethical findings, resolve reviewer remarks, and note required modifications..."
                                        class="reo-textarea"
                                    ></textarea>

                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] text-ink-muted" x-text="synthesisDirty ? 'Unsaved draft edits' : 'Synced with record'"></span>
                                        <button
                                            type="button"
                                            @click="saveSynthesis()"
                                            :disabled="savingSynthesis"
                                            class="reo-btn reo-btn-secondary reo-btn-sm !min-h-[36px] text-xs transition-colors duration-150"
                                        >
                                            <span x-show="savingSynthesis" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span>Save Notes</span>
                                        </button>
                                    </div>
                                </div>
                            @endif
                        </div>

                        {{-- TAB 2: REVIEWER EVALUATIONS --}}
                        <div
                            x-show="activeRailTab === 'evaluations'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-3.5"
                        >
                            @if (empty($reviewerEvaluations))
                                <div class="p-4 rounded-xl bg-surface-muted/70 text-xs text-ink-muted leading-relaxed">
                                    @if ($protocol->review_type === ReviewType::Exempt)
                                        This protocol follows the <strong>Exempt Review</strong> pathway and does not require external reviewer assignments.
                                    @else
                                        No ethics reviewers have been assigned or submitted evaluations yet.
                                    @endif
                                </div>
                            @else
                                @foreach ($reviewerEvaluations as $idx => $eval)
                                    @php
                                        $decisionTone = match ($eval['decision']) {
                                            'approved' => 'reo-status-approved',
                                            'disapproved' => 'reo-status-action',
                                            'minor_modifications', 'major_modifications' => 'reo-status-triage',
                                            default => 'reo-status-review',
                                        };
                                    @endphp
                                    <article
                                        x-data="{ expanded: {{ $idx === 0 ? 'true' : 'false' }} }"
                                        class="rounded-xl overflow-hidden bg-surface-muted/65"
                                    >
                                        <button
                                            type="button"
                                            @click="expanded = !expanded"
                                            class="w-full px-3.5 py-3 text-left flex items-start justify-between gap-2 hover:bg-surface-muted transition-colors duration-150"
                                            :aria-expanded="expanded.toString()"
                                        >
                                            <div class="min-w-0">
                                                <div class="flex flex-wrap items-center gap-1.5">
                                                    <span class="reo-code !text-[11px]">{{ $eval['blind_label'] }}</span>
                                                    <span class="font-bold text-xs text-ink truncate">{{ $eval['reviewer_name'] }}</span>
                                                </div>
                                                <p class="text-[11px] text-ink-muted truncate mt-0.5" title="{{ $eval['expertise'] ?: 'General Ethics Reviewer' }}">
                                                    {{ $eval['expertise'] ?: 'General Ethics Reviewer' }}
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <span class="reo-status !text-[10px] {{ $eval['is_completed'] ? $decisionTone : 'reo-status-review' }}">
                                                    {{ $eval['decision'] ? ucwords(str_replace('_', ' ', $eval['decision'])) : ucfirst(str_replace('_', ' ', $eval['status'])) }}
                                                </span>
                                                <svg class="w-4 h-4 text-ink-muted transition-transform duration-150" :class="expanded ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                </svg>
                                            </div>
                                        </button>

                                        <div
                                            x-show="expanded"
                                            x-cloak
                                            x-transition:enter="transition-opacity ease-out duration-150"
                                            x-transition:enter-start="opacity-0"
                                            x-transition:enter-end="opacity-100"
                                            class="px-3.5 pb-3.5 pt-2.5 border-t border-hairline-subtle space-y-3 text-xs bg-surface-card/70"
                                        >
                                            <div>
                                                <span class="reo-label mb-1">Summary Remarks</span>
                                                @if (! empty($eval['summary_remarks']))
                                                    <p class="text-ink-secondary whitespace-pre-line leading-relaxed">{{ $eval['summary_remarks'] }}</p>
                                                @else
                                                    <p class="text-ink-muted italic">No summary remarks submitted yet.</p>
                                                @endif
                                            </div>

                                            @if (! empty($eval['document_remarks']))
                                                <div class="pt-2.5 border-t border-hairline-subtle space-y-2">
                                                    <span class="reo-label mb-0">Document Annotations ({{ count($eval['document_remarks']) }})</span>
                                                    @foreach ($eval['document_remarks'] as $docRem)
                                                        <button
                                                            type="button"
                                                            @click="focusDocument({{ (int) $docRem['document_id'] }})"
                                                            class="w-full text-left p-2.5 rounded-lg bg-surface-card hover:bg-crimson-50/40 transition-colors duration-150 space-y-1"
                                                        >
                                                            <div class="flex items-center justify-between gap-2">
                                                                <span class="font-semibold text-crimson truncate" title="{{ $docRem['original_filename'] }}">
                                                                    {{ $docRem['slot_label'] ?: $docRem['original_filename'] }} (v{{ $docRem['version'] }})
                                                                </span>
                                                                @if ($docRem['action_required'])
                                                                    <span class="reo-status reo-status-action !text-[10px] shrink-0">Action</span>
                                                                @endif
                                                            </div>
                                                            <p class="text-ink-secondary whitespace-pre-line leading-relaxed">{{ $docRem['remarks'] }}</p>
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @endif

                                            @if (! empty($eval['evaluation_files']))
                                                <div class="pt-2.5 border-t border-hairline-subtle space-y-1.5">
                                                    <span class="reo-label mb-0">Confidential Sheets</span>
                                                    @foreach ($eval['evaluation_files'] as $ef)
                                                        <div class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg bg-surface-card">
                                                            <button
                                                                type="button"
                                                                @click="focusDocument({{ (int) $ef['id'] }})"
                                                                class="font-medium text-ink hover:text-crimson truncate text-left transition-colors duration-150"
                                                                title="{{ $ef['original_filename'] }}"
                                                            >
                                                                {{ $ef['original_filename'] }}
                                                            </button>
                                                            <a href="{{ $ef['download_url'] }}" class="font-semibold text-crimson hover:underline shrink-0">Download</a>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            @endif
                        </div>

                        {{-- TAB 3: LETTERS & CERTIFICATES --}}
                        <div
                            id="chair-rail-letters"
                            x-show="activeRailTab === 'letters'"
                            @if ($defaultRailTab !== 'letters') x-cloak @endif
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-5"
                        >
                            @if ($isApproved)
                                {{-- Approved Protocol: Clearance Certificate Studio FIRST at the very top of Letters --}}
                                @include('chair.partials.certificate_studio')

                                {{-- Collapsed Recommendation Letter Archive BELOW (only if prior letters exist) --}}
                                @if ($hasExistingRecLetters)
                                    <div class="pt-4 border-t border-hairline-subtle space-y-3">
                                        <button
                                            type="button"
                                            @click="openApprovedRecArchive = !openApprovedRecArchive"
                                            class="w-full min-h-[44px] px-3.5 py-2.5 rounded-xl bg-surface-muted/70 hover:bg-surface-muted flex items-center justify-between text-left transition-colors duration-150"
                                        >
                                            <span class="text-xs font-bold text-ink-secondary">
                                                Prior Recommendation Letters ({{ count($recommendationLetterForm['existing_letters'] ?? []) }})
                                            </span>
                                            <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openApprovedRecArchive ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                            </svg>
                                        </button>
                                        <div x-show="openApprovedRecArchive" x-cloak x-transition.opacity.duration.150ms>
                                            @include('chair.partials.recommendation_letter_studio')
                                        </div>
                                    </div>
                                @endif
                            @elseif ($isReadyForDecision && $allReviewersApproved)
                                {{-- Unanimous Reviewer Approval: Hide Recommendation Letter by default unless Chair selects Modifications Required --}}
                                <div class="rounded-xl bg-emerald-50/85 p-3.5 text-xs text-ink-secondary space-y-2 leading-relaxed">
                                    <p class="font-bold text-status-approved">All Assigned Reviewers Recommended Approval</p>
                                    <p>Approve this protocol in the <strong>Decision</strong> tab to immediately unlock and seal the Ethics Clearance Certificate &amp; Cover Letter below.</p>
                                    <button
                                        type="button"
                                        @click="activeRailTab = 'decision'; verdictDecision = 'approved'"
                                        class="reo-btn reo-btn-success reo-btn-sm w-full min-h-[40px] transition-colors duration-150"
                                    >
                                        Go to Final Approval Verdict
                                    </button>
                                </div>

                                @include('chair.partials.certificate_studio')

                                <div
                                    x-show="verdictDecision === 'modifications_required' || showRecLetterOverride"
                                    x-cloak
                                    x-transition.opacity.duration.150ms
                                    class="pt-4 border-t border-hairline-subtle space-y-3"
                                >
                                    @include('chair.partials.recommendation_letter_studio')
                                </div>

                                <div
                                    x-show="verdictDecision !== 'modifications_required' && !showRecLetterOverride"
                                    class="pt-3 border-t border-hairline-subtle text-center"
                                >
                                    <button
                                        type="button"
                                        @click="verdictDecision = 'modifications_required'; showRecLetterOverride = true"
                                        class="text-xs font-semibold text-ink-muted hover:text-crimson transition-colors duration-150 min-h-[36px] px-2"
                                    >
                                        Need modifications instead? Open Recommendation Letter Studio
                                    </button>
                                </div>
                            @else
                                {{-- Sub-toggle between Recommendation Letter & Clearance Certificate Studios --}}
                                <div class="reo-segmented grid-cols-2" role="tablist" aria-label="Official document studios">
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="(letterSubTab === 'recommendation').toString()"
                                        @click="letterSubTab = 'recommendation'"
                                        class="reo-segmented-btn !min-h-[38px] !px-2 !text-xs"
                                        :class="letterSubTab === 'recommendation' ? 'reo-segmented-btn-active' : ''"
                                    >
                                        Recommendation Letter
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        :aria-selected="(letterSubTab === 'certificate').toString()"
                                        @click="letterSubTab = 'certificate'"
                                        class="reo-segmented-btn !min-h-[38px] !px-2 !text-xs"
                                        :class="letterSubTab === 'certificate' ? 'reo-segmented-btn-active' : ''"
                                    >
                                        Clearance Certificate
                                    </button>
                                </div>

                                <div x-show="letterSubTab === 'recommendation'" x-transition.opacity.duration.150ms class="space-y-3">
                                    @if (! empty($recommendationLetterForm['can_generate']))
                                        <div class="rounded-xl bg-amber-50/75 px-3.5 py-2.5 text-xs text-ink-secondary leading-relaxed">
                                            <strong class="text-ink">Pre-Revision Release:</strong> Compiled anonymized reviewer remarks are pre-loaded below. Issuing this letter attaches the official PDF, notifies the researcher, and transitions the protocol to <strong>Waiting for Revision</strong>.
                                        </div>
                                    @endif
                                    @include('chair.partials.recommendation_letter_studio')
                                </div>

                                <div x-show="letterSubTab === 'certificate'" x-cloak x-transition.opacity.duration.150ms>
                                    @include('chair.partials.certificate_studio')
                                </div>
                            @endif
                        </div>

                        {{-- TAB 4: UNIFIED CHRONOLOGICAL TIMELINE --}}
                        <div
                            x-show="activeRailTab === 'timeline'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-3.5"
                        >
                            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter chair timeline">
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
                                    Feedback (<span class="reo-tabular">{{ $feedbackTimelineCount }}</span>)
                                </button>
                                <button
                                    type="button"
                                    @click="timelineFilter = 'audit'"
                                    class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors duration-150"
                                    :class="timelineFilter === 'audit' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                >
                                    Audit (<span class="reo-tabular">{{ $auditTimelineCount }}</span>)
                                </button>
                            </div>

                            @if ($timelineItems->isEmpty())
                                <p class="text-xs text-ink-muted py-4 text-center">No timeline entries recorded yet.</p>
                            @else
                                <div class="divide-y divide-hairline-subtle">
                                    @foreach ($timelineItems as $item)
                                        <div
                                            x-show="timelineFilter === 'all' || timelineFilter === '{{ $item['group'] }}'"
                                            class="py-3 space-y-1 text-xs"
                                        >
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="reo-status {{ $item['tone'] }} !text-[10px]">{{ $item['kind'] }}</span>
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
                                        No committee notices or revision rounds logged yet.
                                    </p>
                                @endif
                                @if ($auditTimelineCount === 0)
                                    <p x-show="timelineFilter === 'audit'" x-cloak class="text-xs text-ink-muted py-4 text-center">
                                        No audit events or appointments recorded yet.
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
