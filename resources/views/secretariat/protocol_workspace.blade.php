@php
    use App\Enums\ProtocolStatus;
    use App\Enums\ReviewType;

    $canAssignReviewers = in_array($protocol->status, [
        ProtocolStatus::NeedsReviewer,
        ProtocolStatus::UnderReview,
        ProtocolStatus::ReviewingRevisions,
    ], true);

    $isAwaitingHardcopy = $protocol->status === ProtocolStatus::AwaitingHardcopy;
    $isRevisionPrecheck = $protocol->status === ProtocolStatus::RevisionSubmitted;
    $isNeedsReviewer = $protocol->status === ProtocolStatus::NeedsReviewer;
    $latestRevision = $revisions->sortByDesc('round_number')->first();

    $recLetterForm = $recommendationLetterForm ?? [];
    $canSendRecLetter = (bool) ($recLetterForm['can_generate'] ?? false);
    $recLetterAlreadyIssuedForRound = (bool) ($recLetterAlreadyIssuedForRound ?? ($recLetterForm['already_issued_for_round'] ?? false));
    $allReviewersApproved = (bool) ($allReviewersApproved ?? ($recLetterForm['all_reviewers_approved'] ?? false));
    $recLetterRound = (int) ($recLetterForm['current_round'] ?? $protocol->current_revision_round);
    $existingRecLetters = $recLetterForm['existing_letters'] ?? [];
    $showRecLetterTab = $canSendRecLetter || ! empty($existingRecLetters);
    $completedEvaluationsCount = $reviewerAssignments->where('status', 'completed')->count();

    $recProtocolChecklist = [
        '1' => 'Anonymity and confidentiality of the data',
        '2' => 'Plan on processing personal data, access, disposal, and terms of use',
        '3' => 'Measures to protect privacy of participants',
        '4' => 'Appropriate mechanisms or interventions to address vulnerability',
        '5' => 'Measures to mitigate risks',
        '6' => 'Disclosure of conflict of interest',
    ];

    $recConsentChecklist = [
        '1' => 'Purpose of the study',
        '2' => 'Expected duration of participation',
        '3' => 'Adequate process for ensuring consent is voluntary',
        '4' => 'Procedures to be carried out',
        '5' => 'Mechanisms in cases of discomforts and risks',
        '6' => 'Benefits to the participants',
        '7' => 'Compensations or reimbursement of expenses',
        '8' => 'Withdrawal of participants from the study anytime without penalty',
        '9' => 'Duties and responsibilities of participants',
        '10' => 'Extent of confidentiality',
        '11' => 'Ensuring language is understood (Translation)',
        '12' => 'Contact person details',
        '13' => 'Include REO contact details',
    ];

    $recRecommendedActions = [
        '1' => 'Please incorporate required information in the revised package',
        '2' => 'For payment at the University Cashier',
    ];

    $initialAiReview = $protocol->ai_suggested_review_type && $protocol->ai_suggested_review_type !== ReviewType::Unassigned
        ? [
            'review_type' => $protocol->ai_suggested_review_type->value,
            'label' => $protocol->ai_suggested_review_type->label(),
            'confidence' => $protocol->ai_confidence !== null ? (float) $protocol->ai_confidence : null,
            'reasoning' => $protocol->ai_reasoning,
            'source' => 'cached',
        ]
        : null;

    $reviewerPickerItems = $availableReviewers->map(static function ($rev): array {
        $expertiseRaw = trim((string) ($rev->reviewer?->expertise ?? ''));
        $tags = $expertiseRaw !== ''
            ? collect(preg_split('/[,;|]+/', $expertiseRaw) ?: [])
                ->map(static fn ($s) => trim((string) $s))
                ->filter()
                ->take(4)
                ->values()
                ->all()
            : [];

        return [
            'id' => (int) $rev->id,
            'name' => (string) $rev->full_name,
            'email' => (string) ($rev->email ?? ''),
            'expertise' => $expertiseRaw !== '' ? $expertiseRaw : 'General Ethics Review',
            'expertise_tags' => $tags,
            'affiliation' => (string) ($rev->reviewer?->affiliation ?? ''),
            'active_count' => (int) ($rev->active_assignments_count ?? 0),
            'already_assigned' => (bool) $rev->already_assigned,
        ];
    })->values()->all();

    $unassignedReviewerIds = $availableReviewers
        ->filter(fn ($r) => ! $r->already_assigned)
        ->pluck('id')
        ->map(fn ($id) => (int) $id)
        ->values()
        ->all();

    // Build unified chronological timeline (Feedbacks, Revisions, Appointments, Audit Trail)
    $timelineItems = collect();

    foreach ($feedbacks as $fb) {
        $timelineItems->push([
            'key' => 'fb-' . $fb->id,
            'group' => 'feedback',
            'kind' => ucwords(str_replace('_', ' ', $fb->category ?? 'Feedback')),
            'tone' => 'reo-status-triage',
            'title' => $fb->author?->full_name ?? 'Committee Notice',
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
            'meta' => 'Scheduled by ' . ($appt->scheduler?->full_name ?? 'Secretariat'),
            'sort_ts' => ($appt->appointment_date ?? $appt->created_at)?->timestamp ?? 0,
        ]);
    }

    foreach ($auditLogs as $log) {
        $transition = ($log->from_status || $log->to_status)
            ? ' (' . ($log->from_status ?: 'start') . ' -> ' . ($log->to_status ?: 'unchanged') . ')'
            : '';

        $timelineItems->push([
            'key' => 'log-' . $log->id,
            'group' => 'audit',
            'kind' => 'Audit',
            'tone' => 'reo-status-neutral',
            'title' => $log->action . $transition,
            'body' => (string) ($log->description ?? ''),
            'meta' => ($log->actor?->full_name ?? 'System') . ($log->created_at ? ' · ' . $log->created_at->format('M d, Y · g:i A') : ''),
            'sort_ts' => $log->created_at?->timestamp ?? 0,
        ]);
    }

    $timelineItems = $timelineItems->sortByDesc('sort_ts')->values();
    $feedbackTimelineCount = $timelineItems->where('group', 'feedback')->count();
    $auditTimelineCount = $timelineItems->where('group', 'audit')->count();

    $hasRecLetterErrors = $errors->hasAny(['title', 'review_type', 'num_sets', 'envelope_type', 'extra_notes', 'deadline', 'ethics_review_1', 'ethics_review_2', 'recommended_actions']);
    $defaultRailTab = match (true) {
        $hasRecLetterErrors && $showRecLetterTab => 'letter',
        $errors->has('reviewer_ids') => 'reviewers',
        default => 'stage',
    };

    $feeAmount = (float) $protocol->category_fee_snapshot;
    $feeDisplay = $feeAmount <= 0
        ? 'Fee Exempt'
        : '₱' . number_format($feeAmount, $feeAmount == floor($feeAmount) ? 0 : 2);
@endphp

<x-layouts.app
    title="Protocol {{ $protocol->display_code }}"
    subtitle="{{ $protocol->study_title }}"
>
    <x-slot:actions>
        <a
            href="{{ route('secretariat.pipeline', ['tab' => $protocol->status->value]) }}"
            class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150"
            aria-label="Back to Pipeline"
            title="Back to Pipeline"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            <span class="hidden sm:inline">Pipeline</span>
        </a>
        @if ($canRevert)
            <button
                type="button"
                @click="window.reoDrawer.open('secretariat-revert-drawer')"
                class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 text-status-action transition-colors duration-150"
                aria-label="Revert Phase"
                title="Revert Phase"
            >
                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
                </svg>
                <span class="hidden sm:inline">Revert Phase</span>
            </button>
        @endif
    </x-slot:actions>

    <script>
        window.reoSecretariatWorkspace = function (config) {
            return {
                activeRailTab: config.defaultRailTab || 'stage',
                timelineFilter: 'all',

                // Reviewer Picker State (scales cleanly to 100+ reviewers)
                allReviewers: Array.isArray(config.reviewers) ? config.reviewers : [],
                selectedReviewerIds: [],
                unassignedIds: config.unassignedIds || [],
                reviewerSearch: '',
                reviewerFilter: 'all', // 'all' | 'low_load' | 'ai' | 'selected'
                reviewerSort: 'workload', // 'workload' | 'name' | 'ai_match'

                // AI Helpers
                aiReview: config.initialAiReview || null,
                aiReviewLoading: false,
                aiSuggestions: [],
                aiSuggestSource: '',
                aiSuggestLoading: false,

                // Revision screening disposition
                screenAction: 'dispatch_reviewers',

                csrfToken() {
                    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                },

                focusDocument(docId) {
                    window.dispatchEvent(new CustomEvent('reo:focus-document', {
                        detail: { protocolId: config.protocolId, documentId: docId },
                    }));
                },

                isReviewerSelected(id) {
                    return this.selectedReviewerIds.includes(Number(id));
                },

                toggleReviewer(id) {
                    const num = Number(id);
                    const rev = this.allReviewers.find((r) => Number(r.id) === num);
                    if (!rev || rev.already_assigned) return;
                    if (this.isReviewerSelected(num)) {
                        this.selectedReviewerIds = this.selectedReviewerIds.filter((x) => x !== num);
                    } else {
                        this.selectedReviewerIds = [...this.selectedReviewerIds, num];
                    }
                },

                removeSelectedReviewer(id) {
                    const num = Number(id);
                    this.selectedReviewerIds = this.selectedReviewerIds.filter((x) => x !== num);
                },

                aiScoreFor(userId) {
                    const found = this.aiSuggestions.find((s) => Number(s.id) === Number(userId));
                    return found && found.score !== undefined && found.score !== null ? Number(found.score) : null;
                },

                aiPercentFor(userId) {
                    const score = this.aiScoreFor(userId);
                    if (score === null) return null;
                    return Math.round(score <= 1 ? score * 100 : score);
                },

                get lowLoadCount() {
                    return this.allReviewers.filter((r) => !r.already_assigned && r.active_count <= 2).length;
                },

                get aiRecommendedCount() {
                    if (this.aiSuggestions.length === 0) return 0;
                    const ids = new Set(this.aiSuggestions.map((s) => Number(s.id)));
                    return this.allReviewers.filter((r) => ids.has(Number(r.id))).length;
                },

                get selectedReviewerObjects() {
                    const idSet = new Set(this.selectedReviewerIds.map(Number));
                    return this.allReviewers.filter((r) => idSet.has(Number(r.id)));
                },

                get filteredReviewers() {
                    const q = this.reviewerSearch.trim().toLowerCase();
                    const tokens = q ? q.split(/\s+/).filter(Boolean) : [];
                    const aiSet = new Set(this.aiSuggestions.map((s) => Number(s.id)));
                    const selSet = new Set(this.selectedReviewerIds.map(Number));

                    let list = this.allReviewers.filter((rev) => {
                        if (this.reviewerFilter === 'low_load' && (rev.already_assigned || rev.active_count > 2)) {
                            return false;
                        }
                        if (this.reviewerFilter === 'ai' && !aiSet.has(Number(rev.id))) {
                            return false;
                        }
                        if (this.reviewerFilter === 'selected' && !selSet.has(Number(rev.id))) {
                            return false;
                        }
                        if (tokens.length > 0) {
                            const hay = `${rev.name} ${rev.email} ${rev.expertise} ${rev.affiliation}`.toLowerCase();
                            for (const tok of tokens) {
                                if (!hay.includes(tok)) return false;
                            }
                        }
                        return true;
                    });

                    return list.slice().sort((a, b) => {
                        if (this.reviewerSort === 'name') {
                            return a.name.localeCompare(b.name);
                        }
                        if (this.reviewerSort === 'ai_match') {
                            const sa = this.aiScoreFor(a.id) ?? -1;
                            const sb = this.aiScoreFor(b.id) ?? -1;
                            if (sb !== sa) return sb - sa;
                            return a.active_count - b.active_count || a.name.localeCompare(b.name);
                        }
                        // Default: lowest workload first, unassigned ahead of already assigned
                        if (a.already_assigned !== b.already_assigned) {
                            return a.already_assigned ? 1 : -1;
                        }
                        if (a.active_count !== b.active_count) {
                            return a.active_count - b.active_count;
                        }
                        return a.name.localeCompare(b.name);
                    });
                },

                clearReviewerFilters() {
                    this.reviewerSearch = '';
                    this.reviewerFilter = 'all';
                },

                async selectAiFilter() {
                    if (this.aiSuggestions.length === 0) {
                        await this.runAiSuggestReviewers();
                    }
                    if (this.aiSuggestions.length > 0) {
                        this.reviewerFilter = 'ai';
                        this.reviewerSort = 'ai_match';
                    }
                },

                async runAiReviewType() {
                    this.aiReviewLoading = true;
                    try {
                        const res = await fetch(config.aiReviewTypeUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.csrfToken(),
                            },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            window.reoToast?.('error', 'AI Recommendation Failed', data.message || 'Unable to generate review type recommendation.');
                            return;
                        }
                        this.aiReview = {
                            review_type: data.suggested_review_type || data.review_type,
                            label: data.label || 'Suggested Review Type',
                            confidence: data.confidence ?? null,
                            reasoning: data.reasoning || '',
                            source: data.source || data.provider || 'ai',
                        };
                        window.reoToast?.('success', 'AI Suggestion Ready', `Suggested pathway: ${this.aiReview.label}`);
                    } catch {
                        window.reoToast?.('error', 'Connection Error', 'Could not reach AI recommendation endpoint.');
                    } finally {
                        this.aiReviewLoading = false;
                    }
                },

                async runAiSuggestReviewers() {
                    this.aiSuggestLoading = true;
                    try {
                        const res = await fetch(config.aiSuggestReviewersUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.csrfToken(),
                            },
                            body: JSON.stringify({ limit: 8 }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            window.reoToast?.('error', 'AI Match Failed', data.message || 'Unable to suggest reviewers.');
                            return;
                        }
                        this.aiSuggestions = Array.isArray(data.suggestions) ? data.suggestions : [];
                        this.aiSuggestSource = data.source || 'ai';

                        const unassignedSet = new Set(this.unassignedIds.map(Number));
                        const matched = this.aiSuggestions
                            .map((s) => Number(s.id))
                            .filter((id) => unassignedSet.has(id))
                            .slice(0, 3);

                        if (matched.length > 0) {
                            const merged = new Set([...this.selectedReviewerIds.map(Number), ...matched]);
                            this.selectedReviewerIds = Array.from(merged);
                        }
                        if (this.aiSuggestions.length > 0) {
                            this.reviewerSort = 'ai_match';
                            this.reviewerFilter = 'ai';
                        }
                        this.activeRailTab = 'reviewers';
                        window.reoToast?.('success', 'Reviewer Matches Ready', `Found ${this.aiSuggestions.length} ranked ethics reviewer candidates.`);
                    } catch {
                        window.reoToast?.('error', 'Connection Error', 'Could not reach AI reviewer matching endpoint.');
                    } finally {
                        this.aiSuggestLoading = false;
                    }
                },
            };
        };
    </script>

    <div
        x-data="reoSecretariatWorkspace({
            protocolId: @js($protocol->id),
            defaultRailTab: @js($defaultRailTab),
            aiReviewTypeUrl: @js(route('committee.ai.review_type', $protocol)),
            aiSuggestReviewersUrl: @js(route('committee.ai.suggest_reviewers', $protocol)),
            initialAiReview: @js($initialAiReview),
            reviewers: @js($reviewerPickerItems),
            unassignedIds: @js($unassignedReviewerIds),
        })"
        class="space-y-4"
    >
        {{-- Compact Context Header Bar --}}
        <section class="reo-card px-4 sm:px-5 py-3.5">
            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                    <span class="reo-code">{{ $protocol->protocol_code ?: $protocol->display_code }}</span>
                    @if ($protocol->reoc_code)
                        <span class="reo-code !text-crimson !bg-crimson-50">REO: {{ $protocol->reoc_code }}</span>
                    @endif
                    <x-ui.status-badge :status="$protocol->status" />
                    <span class="text-xs font-semibold text-ink-secondary">
                        {{ $protocol->review_type->label() }}
                    </span>
                    @if ($protocol->current_revision_round > 0)
                        <span class="text-xs font-semibold text-ink-muted reo-tabular">
                            &middot; Rev Round {{ $protocol->current_revision_round }}
                        </span>
                    @endif
                </div>

                <h2 class="font-heading text-base sm:text-lg font-bold text-ink leading-snug break-words">
                    {{ $protocol->study_title }}
                </h2>

                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                    <span class="text-ink-secondary font-medium">
                        {{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}
                    </span>
                    @if ($protocol->researcher?->resolved_college_name)
                        <span aria-hidden="true">&middot;</span>
                        <span>{{ $protocol->researcher->resolved_college_name }}</span>
                    @endif
                    <span aria-hidden="true">&middot;</span>
                    <span class="reo-tabular">
                        {{ $protocol->category_name_snapshot ?: $protocol->project_type }} ({{ $feeDisplay }} &middot; OR {{ $protocol->or_status->label() }})
                    </span>
                    <span aria-hidden="true">&middot;</span>
                    <span class="reo-tabular">
                        Submitted {{ $protocol->created_at?->format('M d, Y') }}
                        @if ($protocol->hardcopy_received_at)
                            &middot; Hardcopy {{ $protocol->hardcopy_received_at->format('M d, Y') }}
                        @endif
                    </span>
                </div>
            </div>
        </section>

        {{-- Calm 2-Pane Operational Studio --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 lg:items-start">
            {{-- Left / Main Pane: Sticky Embedded Document Viewer --}}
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
                    {{-- Segmented Tab Bar --}}
                    <div class="p-2.5 border-b border-hairline-subtle bg-surface-50 shrink-0">
                        <div class="reo-segmented {{ $showRecLetterTab ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3' }}" role="tablist" aria-label="Secretariat workspace panels">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'stage').toString()"
                                @click="activeRailTab = 'stage'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'stage' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Stage Action</span>
                                @if ($isAwaitingHardcopy || $isRevisionPrecheck || $isNeedsReviewer)
                                    <span class="w-1.5 h-1.5 rounded-full bg-crimson shrink-0" aria-hidden="true"></span>
                                @endif
                            </button>

                            @if ($showRecLetterTab)
                                <button
                                    type="button"
                                    role="tab"
                                    :aria-selected="(activeRailTab === 'letter').toString()"
                                    @click="activeRailTab = 'letter'"
                                    class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                    :class="activeRailTab === 'letter' ? 'reo-segmented-btn-active' : ''"
                                >
                                    <span>Rec. Letter</span>
                                    @if ($canSendRecLetter)
                                        <span class="w-1.5 h-1.5 rounded-full bg-status-triage shrink-0" aria-hidden="true"></span>
                                    @endif
                                </button>
                            @endif

                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(activeRailTab === 'reviewers').toString()"
                                @click="activeRailTab = 'reviewers'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="activeRailTab === 'reviewers' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Reviewers</span>
                                <span class="reo-tabular text-[11px] opacity-80">({{ $reviewerAssignments->count() }})</span>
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
                        {{-- TAB 1: STAGE ACTION --}}
                        <div
                            x-show="activeRailTab === 'stage'"
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-5"
                        >
                            @if ($isAwaitingHardcopy)
                                {{-- Active Action: Log Hardcopy Receipt --}}
                                <div class="space-y-3.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Log Hardcopy Receipt</h3>
                                        <span class="reo-status reo-status-triage">Action Required</span>
                                    </div>
                                    <p class="text-xs text-ink-secondary leading-relaxed">
                                        Confirm physical dossier copies delivered to the REO office. Logging receipt advances this protocol immediately to the Committee Chair for review track classification.
                                    </p>
                                    <form
                                        method="POST"
                                        action="{{ route('secretariat.protocols.hardcopy', $protocol) }}"
                                        class="space-y-3.5"
                                        @submit.prevent="window.reoConfirm({
                                            title: 'Confirm Hardcopy Receipt',
                                            message: 'Confirm physical dossier receipt for {{ addslashes($protocol->display_code) }}? The protocol will advance immediately to the Committee Chair for review type classification.',
                                            confirmText: 'Log Hardcopy Received',
                                            variant: 'success'
                                        }).then(ok => { if (ok) $el.submit(); })"
                                    >
                                        @csrf
                                        <div>
                                            <label for="ws-hardcopy-notes" class="reo-label">Receipt Notes (Optional)</label>
                                            <textarea
                                                id="ws-hardcopy-notes"
                                                name="notes"
                                                rows="3"
                                                placeholder="Received by clerk, envelope count, physical verification remarks..."
                                                class="reo-textarea min-h-[76px]"
                                            >{{ old('notes') }}</textarea>
                                        </div>
                                        <button type="submit" class="reo-btn reo-btn-success w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150">
                                            Log Hardcopy Received &amp; Send to Chair
                                        </button>
                                    </form>
                                </div>
                            @elseif ($isRevisionPrecheck)
                                {{-- Active Action: Revision Completeness Pre-Check --}}
                                <div class="space-y-4">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-crimson">Revision Completeness Pre-Check</h3>
                                        <span class="reo-status reo-status-triage">Round {{ $protocol->current_revision_round }}</span>
                                    </div>

                                    @if ($latestRevision?->researcher_notes)
                                        <div class="p-3.5 rounded-xl bg-surface-muted/75 text-xs space-y-1">
                                            <span class="font-bold uppercase tracking-wider text-ink-muted">Researcher Response Notes</span>
                                            <p class="text-ink-secondary whitespace-pre-line break-words">{{ $latestRevision->researcher_notes }}</p>
                                        </div>
                                    @endif

                                    <form method="POST" action="{{ route('secretariat.protocols.screen_revision', $protocol) }}" class="space-y-4">
                                        @csrf
                                        <fieldset class="space-y-2">
                                            <legend class="reo-label">Screening Disposition</legend>

                                            <label class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150" :class="screenAction === 'dispatch_reviewers' ? 'bg-crimson-50/85 ring-1 ring-crimson/25' : 'bg-surface-muted/65 hover:bg-surface-muted'">
                                                <input type="radio" name="action" value="dispatch_reviewers" x-model="screenAction" class="mt-0.5 text-crimson focus:ring-crimson">
                                                <span class="text-xs min-w-0">
                                                    <span class="font-bold text-ink block">Dispatch to Assigned Reviewers</span>
                                                    <span class="text-ink-muted block mt-0.5">Package is complete and requires ethics reviewer re-evaluation.</span>
                                                </span>
                                            </label>

                                            <label class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150" :class="screenAction === 'fast_track_chair' ? 'bg-crimson-50/85 ring-1 ring-crimson/25' : 'bg-surface-muted/65 hover:bg-surface-muted'">
                                                <input type="radio" name="action" value="fast_track_chair" x-model="screenAction" class="mt-0.5 text-crimson focus:ring-crimson">
                                                <span class="text-xs min-w-0">
                                                    <span class="font-bold text-ink block">Fast-Track Minor Revision to Chair</span>
                                                    <span class="text-ink-muted block mt-0.5">Bypass reviewer queue and route directly to the Chair Signatory Desk.</span>
                                                </span>
                                            </label>

                                            <label class="flex items-start gap-2.5 p-3 rounded-xl cursor-pointer transition-colors duration-150" :class="screenAction === 'return_incomplete' ? 'bg-rose-50/85 ring-1 ring-status-action/25' : 'bg-surface-muted/65 hover:bg-surface-muted'">
                                                <input type="radio" name="action" value="return_incomplete" x-model="screenAction" class="mt-0.5 text-crimson focus:ring-crimson">
                                                <span class="text-xs min-w-0">
                                                    <span class="font-bold text-status-action block">Return Incomplete to Researcher</span>
                                                    <span class="text-ink-muted block mt-0.5">Required revised documents or compliance items are missing.</span>
                                                </span>
                                            </label>
                                        </fieldset>

                                        <div>
                                            <label for="ws-screen-notes" class="reo-label">
                                                Screening Notes <span x-show="screenAction === 'return_incomplete'" x-transition.opacity.duration.150ms class="text-status-action">(Required)</span>
                                            </label>
                                            <textarea
                                                id="ws-screen-notes"
                                                name="notes"
                                                rows="3"
                                                :required="screenAction === 'return_incomplete'"
                                                placeholder="Provide screening notes for reviewers, Chair, or missing item instructions..."
                                                class="reo-textarea"
                                            >{{ old('notes') }}</textarea>
                                            @error('notes')
                                                <p class="reo-error-text">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        <button
                                            type="submit"
                                            class="reo-btn w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                            :class="screenAction === 'return_incomplete' ? 'reo-btn-danger' : 'reo-btn-primary'"
                                        >
                                            Confirm Revision Screening
                                        </button>
                                    </form>
                                </div>
                            @elseif ($isNeedsReviewer)
                                {{-- Active Action: Assign Ethics Reviewers CTA --}}
                                <div class="rounded-xl bg-crimson-50/70 p-4 space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-crimson">Ready for Reviewer Assignment</h3>
                                        <span class="reo-status reo-status-triage">Action Required</span>
                                    </div>
                                    <p class="text-xs text-ink-secondary leading-relaxed">
                                        The Chair classified this study under <strong>{{ $protocol->review_type->label() }}</strong>. Select conflict-free ethics reviewers to begin SOP 4.3 blind evaluation.
                                    </p>
                                    <div class="flex flex-col sm:flex-row gap-2 pt-1">
                                        <button
                                            type="button"
                                            @click="activeRailTab = 'reviewers'"
                                            class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150"
                                        >
                                            Open Reviewer Picker
                                        </button>
                                        <button
                                            type="button"
                                            @click="runAiSuggestReviewers()"
                                            :disabled="aiSuggestLoading"
                                            class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150"
                                        >
                                            <span x-show="aiSuggestLoading" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span>AI Suggest</span>
                                        </button>
                                    </div>
                                </div>
                            @else
                                {{-- Calm Current Stage Summary --}}
                                <div class="rounded-xl bg-surface-muted/75 p-4 space-y-2.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-bold uppercase tracking-wider text-ink-muted">Current Stage</span>
                                        <x-ui.status-badge :status="$protocol->status" />
                                    </div>
                                    <p class="text-ink-secondary leading-relaxed">
                                        @switch($protocol->status)
                                            @case(ProtocolStatus::AwaitingClassification)
                                                Physical hardcopy receipt has been logged. Waiting for the Committee Chair to classify the review pathway.
                                                @break
                                            @case(ProtocolStatus::UnderReview)
                                            @case(ProtocolStatus::ReviewingRevisions)
                                                Active ethics evaluation in progress ({{ $reviewerAssignments->where('status', 'completed')->count() }}/{{ $reviewerAssignments->count() }} reviewers completed). You can add additional reviewers in the Reviewers tab if needed.
                                                @break
                                            @case(ProtocolStatus::ReadyForChairDecision)
                                                Ethics evaluations are complete. Queued on the Committee Chair Signatory Desk for synthesis and final ethical verdict.
                                                @break
                                            @case(ProtocolStatus::WaitingForRevision)
                                                Returned to the Principal Investigator for delta revisions.
                                                @break
                                            @case(ProtocolStatus::Approved)
                                                Ethical clearance approved{{ $protocol->expires_at ? ' (valid until ' . $protocol->expires_at->format('M d, Y') . ')' : '' }}.
                                                @break
                                            @case(ProtocolStatus::Disapproved)
                                                Protocol has a terminal verdict of Disapproved.
                                                @break
                                            @default
                                                Protocol is currently in {{ $protocol->status->label() }}.
                                        @endswitch
                                    </p>
                                    @if ($canAssignReviewers)
                                        <button
                                            type="button"
                                            @click="activeRailTab = 'reviewers'"
                                            class="reo-btn reo-btn-secondary reo-btn-sm w-full min-h-[40px] mt-1 transition-colors duration-150"
                                        >
                                            Manage Assigned Reviewers ({{ $reviewerAssignments->count() }})
                                        </button>
                                    @endif
                                </div>
                            @endif

                            {{-- Post-Review Recommendation Letter / Unanimous Approval Status Card --}}
                            @if ($protocol->status === ProtocolStatus::ReadyForChairDecision && $allReviewersApproved)
                                <div class="rounded-xl bg-emerald-50/85 p-4 space-y-2 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Unanimous Reviewer Approval</h3>
                                        <span class="reo-status reo-status-approved !text-[10px] shrink-0">Chair Desk</span>
                                    </div>
                                    <p class="text-ink-secondary leading-relaxed">
                                        All assigned reviewers recommended Approval. Queued on the REO Chair Signatory Desk for final approval and clearance issuance.
                                    </p>
                                </div>
                            @elseif ($canSendRecLetter)
                                <div class="rounded-xl bg-amber-50/80 p-4 space-y-2.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Generate &amp; Send Recommendation Letter</h3>
                                        <span class="reo-status reo-status-triage !text-[10px] shrink-0">
                                            Round {{ $recLetterRound }}
                                        </span>
                                    </div>
                                    <p class="text-ink-secondary leading-relaxed">
                                        Compile reviewer remarks ({{ $completedEvaluationsCount }}/{{ $reviewerAssignments->count() }} completed) into the official WMSU Result of Review PDF and issue it to the researcher before revisions start.
                                    </p>
                                    <button
                                        type="button"
                                        @click="activeRailTab = 'letter'"
                                        class="reo-btn reo-btn-primary reo-btn-sm w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                    >
                                        Generate &amp; Send Recommendation Letter
                                    </button>
                                </div>
                            @elseif ($recLetterAlreadyIssuedForRound && in_array($protocol->status, [ProtocolStatus::ReadyForChairDecision, ProtocolStatus::WaitingForRevision], true))
                                <div class="rounded-xl bg-surface-muted/75 p-4 space-y-2.5 text-xs">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Recommendation Letter Issued</h3>
                                        <span class="reo-status reo-status-approved !text-[10px]">
                                            Recommendation Letter Already Issued for Round {{ $recLetterRound }}
                                        </span>
                                    </div>
                                    <p class="text-ink-secondary leading-relaxed">
                                        Only one Recommendation Letter is permitted per review round. A new letter unlocks after the researcher submits the next revision round and reviewers finish re-evaluation.
                                    </p>
                                    @if ($showRecLetterTab)
                                        <button
                                            type="button"
                                            @click="activeRailTab = 'letter'"
                                            class="reo-btn reo-btn-secondary reo-btn-sm w-full min-h-[40px] transition-colors duration-150"
                                        >
                                            View Issued Recommendation Letter
                                        </button>
                                    @endif
                                </div>
                            @endif

                            {{-- AI Review Type Advisory Helper --}}
                            <div class="pt-4 border-t border-hairline-subtle space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="reo-label mb-0">AI Review Type Helper</span>
                                    <button
                                        type="button"
                                        @click="runAiReviewType()"
                                        :disabled="aiReviewLoading"
                                        class="reo-btn reo-btn-secondary reo-btn-sm !min-h-[36px] text-xs transition-colors duration-150"
                                    >
                                        <span x-show="aiReviewLoading" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                        <span x-text="aiReview ? 'Refresh Advisory' : 'Analyze Pathway'"></span>
                                    </button>
                                </div>

                                <div
                                    x-show="aiReview"
                                    x-cloak
                                    x-transition:enter="transition ease-out duration-150"
                                    x-transition:enter-start="opacity-0"
                                    x-transition:enter-end="opacity-100"
                                    class="p-3 rounded-xl bg-surface-muted/75 text-xs space-y-1"
                                >
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-bold text-crimson" x-text="aiReview?.label"></span>
                                        <span x-show="aiReview?.confidence !== null" class="text-ink-muted reo-tabular" x-text="Math.round((aiReview?.confidence || 0) * (aiReview?.confidence <= 1 ? 100 : 1)) + '% confidence'"></span>
                                    </div>
                                    <p class="text-ink-secondary break-words leading-relaxed" x-text="aiReview?.reasoning"></p>
                                    <p class="text-[11px] text-ink-muted">Advisory only. Committee Chair confirms classification.</p>
                                </div>
                            </div>

                            {{-- Quick Access: Official Letters & Confidential Reviewer Files --}}
                            @if ($officialDocuments->isNotEmpty() || $reviewerEvaluationDocuments->isNotEmpty())
                                <div class="pt-4 border-t border-hairline-subtle space-y-3">
                                    @if ($officialDocuments->isNotEmpty())
                                        <div class="space-y-1.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="reo-label mb-0">Official Letters &amp; Certificates</span>
                                                <span class="text-xs text-ink-muted reo-tabular">{{ $officialDocuments->count() }}</span>
                                            </div>
                                            <div class="divide-y divide-hairline-subtle rounded-xl bg-surface-muted/65 overflow-hidden">
                                                @foreach ($officialDocuments as $doc)
                                                    <div class="px-3 py-2.5 flex items-center justify-between gap-2 text-xs">
                                                        <button
                                                            type="button"
                                                            @click="focusDocument({{ $doc->id }})"
                                                            class="min-w-0 text-left group"
                                                            title="{{ $doc->original_filename }}"
                                                        >
                                                            <span class="font-semibold text-ink group-hover:text-crimson block truncate transition-colors duration-150">
                                                                {{ $doc->role_scope->label() }} (v{{ $doc->version }})
                                                            </span>
                                                            <span class="text-[11px] text-ink-muted block truncate">{{ $doc->created_at?->format('M d, Y') }}</span>
                                                        </button>
                                                        <a
                                                            href="{{ route('documents.serve', $doc) }}?download=1"
                                                            class="text-xs font-semibold text-crimson hover:underline shrink-0 py-1.5 px-1"
                                                        >
                                                            Download
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    @if ($reviewerEvaluationDocuments->isNotEmpty())
                                        <div class="space-y-1.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="reo-label mb-0">Reviewer Evaluation Sheets</span>
                                                <span class="reo-status reo-status-review !text-[10px]">Committee Only</span>
                                            </div>
                                            <div class="divide-y divide-hairline-subtle rounded-xl bg-surface-muted/65 overflow-hidden">
                                                @foreach ($reviewerEvaluationDocuments as $doc)
                                                    <div class="px-3 py-2.5 flex items-center justify-between gap-2 text-xs">
                                                        <button
                                                            type="button"
                                                            @click="focusDocument({{ $doc->id }})"
                                                            class="min-w-0 text-left group"
                                                            title="{{ $doc->original_filename }}"
                                                        >
                                                            <span class="font-semibold text-ink group-hover:text-crimson block truncate transition-colors duration-150">
                                                                {{ $doc->original_filename }}
                                                            </span>
                                                            <span class="text-[11px] text-ink-muted block truncate">
                                                                {{ $doc->uploader?->full_name ?? 'Reviewer' }} &middot; {{ $doc->created_at?->format('M d, Y') }}
                                                            </span>
                                                        </button>
                                                        <a
                                                            href="{{ route('documents.serve', $doc) }}?download=1"
                                                            class="text-xs font-semibold text-ink-secondary hover:text-crimson shrink-0 py-1.5 px-1"
                                                        >
                                                            Download
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>

                        {{-- TAB: RECOMMENDATION LETTER STUDIO (Secretariat & Chair Pre-Revision Process) --}}
                        @if ($showRecLetterTab)
                            <div
                                x-show="activeRailTab === 'letter'"
                                @if ($defaultRailTab !== 'letter') x-cloak @endif
                                x-transition:enter="transition-opacity ease-out duration-150"
                                x-transition:enter-start="opacity-0"
                                x-transition:enter-end="opacity-100"
                                x-data="{
                                    openHistory: false,
                                    openSec1: true,
                                    openSec2: false,
                                    openSec3: true,
                                    sec1: @js(array_map('strval', (array) old('ethics_review_1', []))),
                                    sec2: @js(array_map('strval', (array) old('ethics_review_2', []))),
                                    actions: @js(array_map('strval', (array) old('recommended_actions', ['1']))),
                                    extraNotes: @js((string) old('extra_notes', $recLetterForm['extra_notes'] ?? '')),
                                    compiledNotes: @js((string) ($recLetterForm['compiled_reviewer_notes'] ?? '')),
                                    toggleAllChecks() {
                                        const allChecked = this.sec1.length === 6 && this.sec2.length === 13;
                                        this.sec1 = allChecked ? [] : ['1', '2', '3', '4', '5', '6'];
                                        this.sec2 = allChecked ? [] : ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'];
                                    }
                                }"
                                class="space-y-4"
                            >
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h3 class="text-sm font-bold text-ink">Result of Review / Recommendation Letter</h3>
                                        @if ($recLetterAlreadyIssuedForRound)
                                            <span class="reo-status reo-status-approved !text-[10px]">
                                                Recommendation Letter Already Issued for Round {{ $recLetterRound }}
                                            </span>
                                        @else
                                            <span class="reo-status {{ $canSendRecLetter ? 'reo-status-triage' : 'reo-status-neutral' }} !text-[10px]">
                                                {{ $canSendRecLetter ? 'Ready' : 'Read-Only' }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-xs text-ink-muted leading-relaxed">
                                        Issued after reviewer evaluation to notify the researcher of required changes and initiate the formal Revision round. Generates the official WMSU Result of Review PDF, attaches it to the protocol, notifies the researcher, and transitions the protocol to <strong>Waiting for Revision</strong>.
                                    </p>
                                </div>

                                {{-- Previously Issued Recommendation Letters --}}
                                @if (! empty($existingRecLetters))
                                    <div class="rounded-xl overflow-hidden bg-surface-muted/70">
                                        <button
                                            type="button"
                                            @click="openHistory = !openHistory"
                                            class="w-full px-3.5 py-2.5 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                                        >
                                            <span class="text-xs font-bold uppercase tracking-wider text-ink-secondary">
                                                Issued Letters (<span class="reo-tabular">{{ count($existingRecLetters) }}</span>)
                                            </span>
                                            <svg class="w-4 h-4 text-ink-muted transition-transform duration-150" :class="openHistory ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                            </svg>
                                        </button>
                                        <div x-show="openHistory" x-cloak class="border-t border-hairline-subtle divide-y divide-hairline-subtle bg-surface-card">
                                            @foreach ($existingRecLetters as $letter)
                                                <div class="px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs">
                                                    <button
                                                        type="button"
                                                        @click="focusDocument({{ (int) $letter['id'] }})"
                                                        class="min-w-0 text-left group"
                                                        title="{{ $letter['original_filename'] }}"
                                                    >
                                                        <span class="font-semibold text-ink group-hover:text-crimson block truncate">
                                                            Version {{ $letter['version'] }}
                                                            @if (! empty($letter['is_current']))
                                                                <span class="text-status-approved font-bold ml-1">Current</span>
                                                            @endif
                                                        </span>
                                                        <span class="text-[11px] text-ink-muted block truncate">{{ $letter['original_filename'] }}</span>
                                                    </button>
                                                    <a href="{{ $letter['download_url'] }}" class="text-xs font-semibold text-crimson hover:underline shrink-0 py-1 px-1">
                                                        Download
                                                    </a>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @if ($canSendRecLetter)
                                    <form
                                        method="POST"
                                        action="{{ $recLetterForm['action_url'] ?? route('committee.protocols.recommendation_letter', $protocol) }}"
                                        class="space-y-4"
                                    >
                                        @csrf

                                        <div class="space-y-3">
                                            <div>
                                                <label for="sec-rec-title" class="reo-label">Study Title on Letter</label>
                                                <input
                                                    id="sec-rec-title"
                                                    type="text"
                                                    name="title"
                                                    value="{{ old('title', $recLetterForm['title'] ?? $protocol->study_title) }}"
                                                    class="reo-input text-xs"
                                                >
                                                @error('title')
                                                    <p class="reo-error-text">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                <div>
                                                    <label for="sec-rec-review-type" class="reo-label">Review Pathway</label>
                                                    @php $secDefaultRt = old('review_type', $recLetterForm['review_type'] ?? 'Expedited Review'); @endphp
                                                    <select id="sec-rec-review-type" name="review_type" class="reo-select text-xs">
                                                        <option value="Exempt Review" @selected($secDefaultRt === 'Exempt Review')>Exempt Review</option>
                                                        <option value="Expedited Review" @selected($secDefaultRt === 'Expedited Review')>Expedited Review</option>
                                                        <option value="Full Board Review" @selected($secDefaultRt === 'Full Board Review')>Full Board Review</option>
                                                    </select>
                                                </div>

                                                <div>
                                                    <label for="sec-rec-deadline" class="reo-label">Revision Deadline</label>
                                                    <input
                                                        id="sec-rec-deadline"
                                                        type="date"
                                                        name="deadline"
                                                        value="{{ old('deadline') }}"
                                                        min="{{ now()->toDateString() }}"
                                                        class="reo-input reo-tabular text-xs"
                                                    >
                                                    @error('deadline')
                                                        <p class="reo-error-text">{{ $message }}</p>
                                                    @enderror
                                                </div>

                                                <div>
                                                    <label for="sec-rec-sets" class="reo-label">Revised Sets</label>
                                                    <input
                                                        id="sec-rec-sets"
                                                        type="text"
                                                        name="num_sets"
                                                        value="{{ old('num_sets', $recLetterForm['num_sets'] ?? '2') }}"
                                                        placeholder="e.g. 2"
                                                        class="reo-input reo-tabular text-xs"
                                                    >
                                                </div>

                                                <div>
                                                    <label for="sec-rec-envelope" class="reo-label">Envelope Color</label>
                                                    <input
                                                        id="sec-rec-envelope"
                                                        type="text"
                                                        name="envelope_type"
                                                        value="{{ old('envelope_type', $recLetterForm['envelope_type'] ?? 'Brown') }}"
                                                        placeholder="e.g., Brown, Blue, Red, White"
                                                        class="reo-input text-xs"
                                                    >
                                                    <p class="reo-help-text">Enter the color only (&ldquo;long expanded envelope&rdquo; is already printed on the form).</p>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Standardized REO Checklists --}}
                                        <div class="space-y-2.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="reo-label mb-0">REO Review Checklists</span>
                                                <button type="button" @click="toggleAllChecks()" class="text-xs font-semibold text-crimson hover:underline">
                                                    <span x-text="(sec1.length === 6 && sec2.length === 13) ? 'Clear All' : 'Check All'"></span>
                                                </button>
                                            </div>

                                            {{-- Section 1: In the Protocol / Proposal --}}
                                            <div class="rounded-xl overflow-hidden bg-surface-muted/65">
                                                <button
                                                    type="button"
                                                    @click="openSec1 = !openSec1"
                                                    class="w-full px-3.5 py-2.5 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                                                >
                                                    <span class="text-xs font-bold text-crimson">
                                                        1. Protocol / Proposal (<span class="reo-tabular" x-text="sec1.length"></span>/6)
                                                    </span>
                                                    <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openSec1 ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                    </svg>
                                                </button>
                                                <div x-show="openSec1" class="p-3 bg-surface-card border-t border-hairline-subtle space-y-1">
                                                    @foreach ($recProtocolChecklist as $val => $label)
                                                        <label class="flex items-start gap-2.5 p-2 min-h-[40px] rounded-md hover:bg-surface-50 cursor-pointer text-xs text-ink-secondary">
                                                            <input
                                                                type="checkbox"
                                                                name="ethics_review_1[]"
                                                                value="{{ $val }}"
                                                                x-model="sec1"
                                                                class="mt-0.5 rounded border-hairline-strong accent-crimson focus:ring-crimson"
                                                            >
                                                            <span>{{ $label }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </div>

                                            {{-- Section 2: In the Informed Consent --}}
                                            <div class="rounded-xl overflow-hidden bg-surface-muted/65">
                                                <button
                                                    type="button"
                                                    @click="openSec2 = !openSec2"
                                                    class="w-full px-3.5 py-2.5 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                                                >
                                                    <span class="text-xs font-bold text-crimson">
                                                        2. Informed Consent (<span class="reo-tabular" x-text="sec2.length"></span>/13)
                                                    </span>
                                                    <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openSec2 ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                    </svg>
                                                </button>
                                                <div x-show="openSec2" x-cloak class="p-3 bg-surface-card border-t border-hairline-subtle space-y-1">
                                                    @foreach ($recConsentChecklist as $val => $label)
                                                        <label class="flex items-start gap-2.5 p-2 min-h-[40px] rounded-md hover:bg-surface-50 cursor-pointer text-xs text-ink-secondary">
                                                            <input
                                                                type="checkbox"
                                                                name="ethics_review_2[]"
                                                                value="{{ $val }}"
                                                                x-model="sec2"
                                                                class="mt-0.5 rounded border-hairline-strong accent-crimson focus:ring-crimson"
                                                            >
                                                            <span>{{ $label }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </div>

                                            {{-- Section 3: Recommended Actions --}}
                                            <div class="rounded-xl overflow-hidden bg-surface-muted/65">
                                                <button
                                                    type="button"
                                                    @click="openSec3 = !openSec3"
                                                    class="w-full px-3.5 py-2.5 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                                                >
                                                    <span class="text-xs font-bold text-ink-secondary">
                                                        3. Recommended Actions (<span class="reo-tabular" x-text="actions.length"></span>/2)
                                                    </span>
                                                    <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openSec3 ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                                    </svg>
                                                </button>
                                                <div x-show="openSec3" class="p-3 bg-surface-card border-t border-hairline-subtle space-y-1">
                                                    @foreach ($recRecommendedActions as $val => $label)
                                                        <label class="flex items-start gap-2.5 p-2 min-h-[40px] rounded-md hover:bg-surface-50 cursor-pointer text-xs text-ink-secondary">
                                                            <input
                                                                type="checkbox"
                                                                name="recommended_actions[]"
                                                                value="{{ $val }}"
                                                                x-model="actions"
                                                                class="mt-0.5 rounded border-hairline-strong accent-crimson focus:ring-crimson"
                                                            >
                                                            <span>{{ $label }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Pre-populated Editable Reviewer Feedback Notes --}}
                                        <div class="space-y-1.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <label for="sec-rec-notes" class="reo-label mb-0">Compiled Reviewer Remarks &amp; Notes</label>
                                                <button
                                                    type="button"
                                                    x-show="compiledNotes.length > 0"
                                                    x-cloak
                                                    @click="extraNotes = compiledNotes"
                                                    class="text-[11px] font-semibold text-crimson hover:underline"
                                                >
                                                    Reload Reviewer Remarks
                                                </button>
                                            </div>
                                            <textarea
                                                id="sec-rec-notes"
                                                name="extra_notes"
                                                x-model="extraNotes"
                                                rows="5"
                                                placeholder="Edit consolidated anonymized reviewer remarks and specific revision instructions..."
                                                class="reo-textarea text-xs"
                                            ></textarea>
                                            <p class="text-[11px] text-ink-muted">Reviewer identities remain strictly anonymized (SOP 4.3) on the generated PDF.</p>
                                        </div>

                                        <div class="space-y-3 pt-3 border-t border-hairline-subtle">
                                            <label class="flex items-start gap-2.5 text-xs text-ink-secondary cursor-pointer leading-relaxed">
                                                <input type="hidden" name="move_to_waiting_for_revision" value="0">
                                                <input
                                                    type="checkbox"
                                                    name="move_to_waiting_for_revision"
                                                    value="1"
                                                    checked
                                                    class="mt-0.5 shrink-0 rounded border-hairline-strong accent-crimson focus:ring-crimson"
                                                >
                                                <span class="min-w-0 break-words">Transition protocol to <strong>Waiting for Revision</strong> and notify researcher immediately</span>
                                            </label>

                                            <div class="space-y-2">
                                                <button
                                                    type="submit"
                                                    name="action"
                                                    value="save"
                                                    class="reo-btn reo-btn-primary w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                                >
                                                    Generate &amp; Issue Recommendation Letter
                                                </button>
                                                <button
                                                    type="submit"
                                                    name="action"
                                                    value="preview"
                                                    formtarget="_blank"
                                                    class="reo-btn reo-btn-secondary w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                                >
                                                    Preview PDF Draft
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                @elseif ($recLetterAlreadyIssuedForRound)
                                    <div class="rounded-xl bg-emerald-50/75 p-4 text-xs text-ink-secondary leading-relaxed space-y-1">
                                        <p class="font-bold text-ink">Recommendation Letter Already Issued for Round {{ $recLetterRound }}</p>
                                        <p>A duplicate Recommendation Letter cannot be generated for the same round. A new letter becomes available once the researcher submits a new revision round and reviewers complete re-evaluation.</p>
                                    </div>
                                @elseif ($protocol->status === ProtocolStatus::ReadyForChairDecision && $allReviewersApproved)
                                    <div class="rounded-xl bg-emerald-50/75 p-4 text-xs text-ink-secondary leading-relaxed">
                                        All assigned reviewers recommended Approval. Queued on the REO Chair Signatory Desk for final approval and clearance issuance.
                                    </div>
                                @else
                                    <div class="rounded-xl bg-surface-muted/75 p-4 text-xs text-ink-muted leading-relaxed">
                                        Recommendation Letter generation is only available after all assigned ethics reviewers finish evaluating this protocol.
                                    </div>
                                @endif
                            </div>
                        @endif

                        {{-- TAB 2: REVIEWERS + SCALABLE SEARCHABLE & FILTERABLE REVIEWER PICKER --}}
                        <div
                            x-show="activeRailTab === 'reviewers'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-5"
                        >
                            {{-- Compact Assigned Reviewers List --}}
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-ink-secondary">Assigned Reviewers</h3>
                                    <span class="text-xs font-semibold text-ink-muted reo-tabular">{{ $reviewerAssignments->count() }} assigned</span>
                                </div>

                                @if ($reviewerAssignments->isNotEmpty())
                                    <div class="divide-y divide-hairline-subtle rounded-xl bg-surface-muted/75 overflow-hidden">
                                        @foreach ($reviewerAssignments as $assignment)
                                            <div class="px-3.5 py-2.5 text-xs space-y-1">
                                                <div class="flex items-center justify-between gap-2">
                                                    <div class="min-w-0 truncate">
                                                        <span class="font-mono font-bold text-crimson mr-1">{{ $assignment->blind_label }}</span>
                                                        <span class="font-semibold text-ink">{{ $assignment->reviewer?->full_name ?? 'Reviewer' }}</span>
                                                    </div>
                                                    <span class="reo-status shrink-0 !text-[10px] {{ $assignment->isCompleted() ? 'reo-status-approved' : 'reo-status-review' }}">
                                                        {{ $assignment->isCompleted() ? 'Done' : ucfirst(str_replace('_', ' ', $assignment->status)) }}
                                                    </span>
                                                </div>
                                                <div class="flex items-center justify-between gap-2 text-[11px] text-ink-muted">
                                                    <span class="truncate">
                                                        @if ($assignment->decision)
                                                            Verdict: <strong class="text-ink-secondary">{{ ucwords(str_replace('_', ' ', $assignment->decision)) }}</strong>
                                                        @else
                                                            Evaluation in progress
                                                        @endif
                                                    </span>
                                                    @if ($assignment->completed_at)
                                                        <span class="reo-tabular shrink-0">{{ $assignment->completed_at->format('M d') }}</span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <p class="text-xs text-ink-muted rounded-xl bg-surface-muted/55 px-3.5 py-3">
                                        No ethics reviewers have been assigned to this protocol yet.
                                    </p>
                                @endif
                            </div>

                            {{-- Scalable Searchable & Filterable Reviewer Picker --}}
                            @if ($canAssignReviewers)
                                <form
                                    method="POST"
                                    action="{{ route('secretariat.protocols.assign_reviewers', $protocol) }}"
                                    class="space-y-3 pt-4 border-t border-hairline-subtle"
                                >
                                    @csrf

                                    {{-- Persistent hidden inputs so selected reviewers remain submitted even when filtered out by search --}}
                                    <template x-for="rid in selectedReviewerIds" :key="'hidden-rev-' + rid">
                                        <input type="hidden" name="reviewer_ids[]" :value="rid">
                                    </template>

                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <h3 class="text-sm font-bold text-ink">Assign Ethics Reviewers</h3>
                                            <p class="text-[11px] text-ink-muted">Additive assignment preserves blind slots.</p>
                                        </div>
                                        <button
                                            type="button"
                                            @click="runAiSuggestReviewers()"
                                            :disabled="aiSuggestLoading"
                                            class="reo-btn reo-btn-secondary reo-btn-sm !min-h-[38px] text-xs transition-colors duration-150"
                                        >
                                            <span x-show="aiSuggestLoading" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                            <span>AI Suggest Reviewers</span>
                                        </button>
                                    </div>

                                    @error('reviewer_ids')
                                        <p class="reo-error-text">{{ $message }}</p>
                                    @enderror

                                    {{-- Instant Search Bar --}}
                                    <div class="relative">
                                        <label for="reviewer-picker-search" class="sr-only">Search ethics reviewers</label>
                                        <svg class="w-4 h-4 text-ink-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                                        </svg>
                                        <input
                                            id="reviewer-picker-search"
                                            type="search"
                                            x-model="reviewerSearch"
                                            placeholder="Search by name, expertise, or department..."
                                            class="reo-input !min-h-[42px] pl-9 pr-8 text-xs"
                                        >
                                        <button
                                            type="button"
                                            x-show="reviewerSearch.length > 0"
                                            x-cloak
                                            @click="reviewerSearch = ''"
                                            class="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-ink-muted hover:text-ink transition-colors duration-150"
                                            aria-label="Clear search"
                                        >
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>

                                    {{-- Filter Chips --}}
                                    <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter reviewers">
                                        <button
                                            type="button"
                                            @click="reviewerFilter = 'all'"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition-colors duration-150"
                                            :class="reviewerFilter === 'all' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                        >
                                            All (<span class="reo-tabular" x-text="allReviewers.length"></span>)
                                        </button>
                                        <button
                                            type="button"
                                            @click="reviewerFilter = 'low_load'"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition-colors duration-150"
                                            :class="reviewerFilter === 'low_load' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                        >
                                            Available &le; 2 (<span class="reo-tabular" x-text="lowLoadCount"></span>)
                                        </button>
                                        <button
                                            type="button"
                                            @click="selectAiFilter()"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition-colors duration-150"
                                            :class="reviewerFilter === 'ai' ? 'bg-crimson text-white' : (aiRecommendedCount > 0 ? 'bg-crimson-50 text-crimson hover:bg-crimson-100' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle')"
                                        >
                                            AI Recommended<span x-show="aiRecommendedCount > 0" x-cloak class="reo-tabular" x-text="' (' + aiRecommendedCount + ')'"></span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="reviewerFilter = 'selected'"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold transition-colors duration-150"
                                            :class="reviewerFilter === 'selected' ? 'bg-crimson text-white' : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                        >
                                            Selected (<span class="reo-tabular" x-text="selectedReviewerIds.length"></span>)
                                        </button>
                                    </div>

                                    {{-- Result Counter + Sort Control --}}
                                    <div class="flex items-center justify-between gap-2 text-[11px] text-ink-muted">
                                        <span class="reo-tabular">
                                            Showing <strong class="text-ink-secondary" x-text="filteredReviewers.length"></strong> of <span x-text="allReviewers.length"></span>
                                        </span>
                                        <div class="flex items-center gap-1.5">
                                            <label for="reviewer-picker-sort" class="sr-only">Sort reviewers</label>
                                            <select
                                                id="reviewer-picker-sort"
                                                x-model="reviewerSort"
                                                class="reo-select !min-h-[34px] !py-1 !pl-2.5 !pr-7 !text-xs !w-auto"
                                            >
                                                <option value="workload">Lowest Workload</option>
                                                <option value="name">Name (A&ndash;Z)</option>
                                                <option value="ai_match">AI Match</option>
                                            </select>
                                        </div>
                                    </div>

                                    {{-- Scrollable Reviewer List --}}
                                    <div class="max-h-72 overflow-y-auto overscroll-contain divide-y divide-hairline-subtle rounded-xl bg-surface-muted/65">
                                        <template x-if="filteredReviewers.length === 0">
                                            <div class="p-5 text-center space-y-2 text-xs text-ink-muted">
                                                <p>No reviewers match your current search or filter.</p>
                                                <button
                                                    type="button"
                                                    @click="clearReviewerFilters()"
                                                    class="text-crimson font-semibold hover:underline"
                                                >
                                                    Reset search &amp; filters
                                                </button>
                                            </div>
                                        </template>

                                        <template x-for="rev in filteredReviewers" :key="rev.id">
                                            <label
                                                class="flex items-start gap-2.5 min-h-[44px] p-3 text-xs transition-colors duration-150"
                                                :class="rev.already_assigned
                                                    ? 'opacity-75 cursor-default bg-surface-muted/40'
                                                    : (isReviewerSelected(rev.id) ? 'bg-crimson-50/75 cursor-pointer' : 'hover:bg-surface-card cursor-pointer')"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :disabled="rev.already_assigned"
                                                    :checked="rev.already_assigned || isReviewerSelected(rev.id)"
                                                    @change="toggleReviewer(rev.id)"
                                                    class="mt-0.5 h-4 w-4 rounded border-hairline-strong accent-crimson focus:ring-crimson shrink-0"
                                                >
                                                <span class="min-w-0 flex-1 space-y-1">
                                                    <span class="flex items-start justify-between gap-2">
                                                        <span class="min-w-0">
                                                            <span class="font-semibold text-ink block leading-snug break-words" x-text="rev.name"></span>
                                                            <span
                                                                x-show="rev.affiliation"
                                                                class="text-[11px] text-ink-muted block truncate"
                                                                :title="rev.affiliation"
                                                                x-text="rev.affiliation"
                                                            ></span>
                                                        </span>
                                                        <span
                                                            class="reo-tabular text-[11px] font-semibold px-1.5 py-0.5 rounded-md shrink-0"
                                                            :class="rev.active_count <= 2 ? 'bg-emerald-50 text-status-approved' : (rev.active_count <= 4 ? 'bg-amber-50 text-status-triage' : 'bg-rose-50 text-status-action')"
                                                            x-text="rev.active_count + ' active'"
                                                        ></span>
                                                    </span>

                                                    {{-- Expertise Chips --}}
                                                    <span class="flex flex-wrap items-center gap-1">
                                                        <template x-for="(tag, idx) in (rev.expertise_tags || [])" :key="rev.id + '-tag-' + idx">
                                                            <span class="inline-block px-1.5 py-0.5 rounded bg-surface-card text-[10px] font-medium text-ink-secondary truncate max-w-[11rem]" :title="tag" x-text="tag"></span>
                                                        </template>
                                                        <span x-show="!rev.expertise_tags || rev.expertise_tags.length === 0" class="text-[11px] text-ink-muted" x-text="rev.expertise"></span>
                                                    </span>

                                                    {{-- Status Badges (Already Assigned / AI Match) --}}
                                                    <span class="flex flex-wrap items-center gap-2" x-show="rev.already_assigned || aiPercentFor(rev.id) !== null">
                                                        <span x-show="rev.already_assigned" class="text-[10px] font-bold uppercase tracking-wider text-status-approved">
                                                            Assigned
                                                        </span>
                                                        <span
                                                            x-show="aiPercentFor(rev.id) !== null"
                                                            class="text-[10px] font-bold uppercase tracking-wider text-crimson reo-tabular"
                                                            x-text="'AI Match ' + aiPercentFor(rev.id) + '%'"
                                                        ></span>
                                                    </span>
                                                </span>
                                            </label>
                                        </template>
                                    </div>

                                    {{-- Selection Summary & Submit Footer --}}
                                    <div class="pt-3 pb-0.5 bg-surface-card border-t border-hairline-subtle space-y-2.5">
                                        <div
                                            x-show="selectedReviewerObjects.length > 0"
                                            x-cloak
                                            x-transition.opacity.duration.150ms
                                            class="flex flex-wrap gap-1.5"
                                        >
                                            <template x-for="sel in selectedReviewerObjects" :key="'chip-' + sel.id">
                                                <span class="inline-flex items-center gap-1 pl-2 pr-1 py-0.5 rounded-md bg-crimson-50 text-crimson text-[11px] font-semibold max-w-full">
                                                    <span class="truncate max-w-[10rem]" x-text="sel.name"></span>
                                                    <button
                                                        type="button"
                                                        @click="removeSelectedReviewer(sel.id)"
                                                        class="p-0.5 rounded hover:bg-crimson-100 transition-colors duration-150"
                                                        :aria-label="'Remove ' + sel.name"
                                                    >
                                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                                        </svg>
                                                    </button>
                                                </span>
                                            </template>
                                        </div>

                                        <button
                                            type="submit"
                                            :disabled="selectedReviewerIds.length === 0"
                                            class="reo-btn reo-btn-primary w-full min-h-[44px] transition-colors duration-150"
                                        >
                                            <span x-text="selectedReviewerIds.length === 1 ? 'Assign 1 Reviewer' : 'Assign ' + selectedReviewerIds.length + ' Reviewers'"></span>
                                        </button>
                                    </div>
                                </form>
                            @else
                                <div class="p-3.5 rounded-xl bg-surface-muted/75 text-xs text-ink-muted leading-relaxed">
                                    Reviewer assignment unlocks once the Committee Chair classifies this protocol as Expedited or Full Board Review.
                                </div>
                            @endif
                        </div>

                        {{-- TAB 3: UNIFIED CHRONOLOGICAL TIMELINE --}}
                        <div
                            x-show="activeRailTab === 'timeline'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-3.5"
                        >
                            {{-- Compact Pill Filter --}}
                            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter timeline entries">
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
                                <p class="text-xs text-ink-muted py-4 text-center">No protocol timeline events recorded yet.</p>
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
                                        No feedback notices or revision rounds logged yet.
                                    </p>
                                @endif
                                @if ($auditTimelineCount === 0)
                                    <p x-show="timelineFilter === 'audit'" x-cloak class="text-xs text-ink-muted py-4 text-center">
                                        No audit events or appointments logged yet.
                                    </p>
                                @endif
                            @endif
                        </div>
                    </div>
                </div>
            </aside>
        </div>

        {{-- Guarded Revert Phase Slide-Over Drawer (z-50, strictly below confirm-modal z-[80]) --}}
        @if ($canRevert)
            <template x-teleport="body">
                <div
                    x-data="reoDrawer('secretariat-revert-drawer')"
                    x-show="isOpen"
                    x-cloak
                    x-transition:enter="transition-opacity ease-out duration-180"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition-opacity ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="fixed inset-0 z-50 isolate"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="revert-drawer-title"
                >
                    <div
                        x-show="isOpen"
                        x-transition:enter="transition-opacity ease-out duration-180"
                        x-transition:enter-start="opacity-0"
                        x-transition:enter-end="opacity-100"
                        x-transition:leave="transition-opacity ease-in duration-150"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0"
                        class="reo-scrim"
                        @click="close()"
                    ></div>

                    <aside
                        x-show="isOpen"
                        x-transition:enter="transition-transform ease-out duration-200"
                        x-transition:enter-start="translate-x-full"
                        x-transition:enter-end="translate-x-0"
                        x-transition:leave="transition-transform ease-in duration-150"
                        x-transition:leave-start="translate-x-0"
                        x-transition:leave-end="translate-x-full"
                        class="reo-drawer w-full max-w-full sm:max-w-lg"
                    >
                        <div class="px-4 sm:px-5 py-4 border-b border-hairline bg-surface-card text-ink flex items-center justify-between gap-3 shrink-0">
                            <div class="min-w-0">
                                <h2 id="revert-drawer-title" class="font-heading text-base font-bold text-ink">Guarded Phase Revert</h2>
                                <p class="text-xs text-ink-muted mt-0.5">Every phase reversal requires a mandatory audit justification.</p>
                            </div>
                            <button type="button" @click="close()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <form
                            method="POST"
                            action="{{ route('secretariat.protocols.revert', $protocol) }}"
                            class="flex-1 flex flex-col min-h-0"
                            @submit.prevent="window.reoConfirm({
                                title: 'Confirm Protocol Phase Revert',
                                message: 'Revert {{ addslashes($protocol->display_code) }} to the selected workflow stage? This event will be permanently recorded in the audit ledger.',
                                confirmText: 'Revert Status',
                                variant: 'danger'
                            }).then(ok => { if (ok) $el.submit(); })"
                        >
                            @csrf
                            <div class="flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5 pb-8 space-y-4">
                                <div class="p-3.5 rounded-xl bg-rose-50/85 text-xs text-status-action flex items-start gap-2.5">
                                    <svg class="w-4 h-4 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                    </svg>
                                    <span class="leading-relaxed">Current Stage: <strong>{{ $protocol->status->label() }}</strong>. Reversing a protocol stage does not erase existing documents or audit logs.</span>
                                </div>

                                <div>
                                    <label for="revert-target-status" class="reo-label">Target Workflow Stage</label>
                                    <select id="revert-target-status" name="target_status" required class="reo-select">
                                        <option value="">Select target stage</option>
                                        @foreach ($revertibleStatuses as $st)
                                            <option value="{{ $st->value }}">{{ $st->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label for="revert-reason" class="reo-label">Mandatory Audit Reason</label>
                                    <textarea
                                        id="revert-reason"
                                        name="reason"
                                        rows="4"
                                        required
                                        minlength="5"
                                        placeholder="Document the exact administrative or procedural reason for reverting this protocol stage..."
                                        class="reo-textarea"
                                    ></textarea>
                                </div>
                            </div>

                            <div class="px-4 sm:px-5 py-4 pb-6 sm:pb-4 border-t border-hairline bg-surface-50 flex items-center justify-end gap-2.5 shrink-0">
                                <button type="button" @click="close()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                                <button type="submit" class="reo-btn reo-btn-danger transition-colors duration-150">Confirm Revert</button>
                            </div>
                        </form>
                    </aside>
                </div>
            </template>
        @endif
    </div>
</x-layouts.app>
