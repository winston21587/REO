@php
    $protocolChecklist = [
        '1' => 'Anonymity and confidentiality of the data',
        '2' => 'Plan on processing personal data, access, disposal, and terms of use',
        '3' => 'Measures to protect privacy of participants',
        '4' => 'Appropriate mechanisms or interventions to address vulnerability',
        '5' => 'Measures to mitigate risks',
        '6' => 'Disclosure of conflict of interest',
    ];

    $consentChecklist = [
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

    $recommendedActions = [
        '1' => 'Please incorporate required information in the revised package',
        '2' => 'For payment at the University Cashier',
    ];

    $existingLetters = $recommendationLetterForm['existing_letters'] ?? [];
    $canGenerateLetter = (bool) ($recommendationLetterForm['can_generate'] ?? false);
    $alreadyIssuedForRound = (bool) ($recommendationLetterForm['already_issued_for_round'] ?? false);
    $currentRound = (int) ($recommendationLetterForm['current_round'] ?? $protocol->current_revision_round);
@endphp

<section
    id="panel-recommendation-letter"
    x-data="{
        openHistory: {{ $alreadyIssuedForRound ? 'true' : 'false' }},
        openSection1: true,
        openSection2: false,
        openSection3: true,
        sec1: [],
        sec2: [],
        actions: ['1'],
        toggleAll() {
            const allChecked = this.sec1.length === 6 && this.sec2.length === 13;
            if (allChecked) {
                this.sec1 = [];
                this.sec2 = [];
            } else {
                this.sec1 = ['1', '2', '3', '4', '5', '6'];
                this.sec2 = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12', '13'];
            }
        }
    }"
    class="reo-card"
>
    <div class="reo-card-header flex-wrap gap-2">
        <div class="min-w-0">
            <h3 class="text-sm font-bold text-ink">Recommendation Letter Studio (Result of Review)</h3>
            <p class="text-xs text-ink-muted mt-0.5">Issued after reviewer evaluation to notify the researcher of required changes and initiate the formal Revision round.</p>
        </div>
        @if ($alreadyIssuedForRound)
            <span class="reo-status reo-status-approved shrink-0">
                Recommendation Letter Already Issued for Round {{ $currentRound }}
            </span>
        @else
            <span class="reo-status {{ $canGenerateLetter ? 'reo-status-review' : 'reo-status-neutral' }} shrink-0">
                {{ $canGenerateLetter ? 'Available' : 'Locked' }}
            </span>
        @endif
    </div>

    <div class="reo-card-body space-y-5">
        {{-- Previously Issued Letters History --}}
        @if (! empty($existingLetters))
            <div class="rounded-xl overflow-hidden bg-surface-muted/70">
                <button
                    type="button"
                    @click="openHistory = !openHistory"
                    class="w-full px-4 py-3 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                >
                    <span class="text-xs font-bold uppercase tracking-wider text-ink-secondary">
                        Issued Recommendation Letters (<span class="reo-tabular">{{ count($existingLetters) }}</span>)
                    </span>
                    <svg class="w-4 h-4 text-ink-muted transition-transform duration-150" :class="openHistory ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>
                <div
                    x-show="openHistory"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-120"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="border-t border-hairline-subtle divide-y divide-hairline-subtle bg-surface-card"
                >
                    @foreach ($existingLetters as $letter)
                        <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                            <div class="min-w-0">
                                <p class="font-semibold text-ink break-words sm:truncate" title="{{ $letter['original_filename'] }}">
                                    Result of Review Letter (v{{ $letter['version'] }})
                                    @if ($letter['is_current'])
                                        <span class="text-status-approved font-bold uppercase tracking-wider ml-1.5">Current</span>
                                    @endif
                                </p>
                                <p class="text-ink-muted break-words sm:truncate">{{ $letter['original_filename'] }}</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <a href="{{ $letter['preview_url'] }}" target="_blank" rel="noopener" class="reo-btn reo-btn-secondary reo-btn-sm flex-1 sm:flex-none">Preview PDF</a>
                                <a href="{{ $letter['download_url'] }}" class="reo-btn reo-btn-primary reo-btn-sm flex-1 sm:flex-none">Download</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if (! $canGenerateLetter)
            @if ($alreadyIssuedForRound)
                <div class="p-4 rounded-xl bg-emerald-50/75 text-xs text-ink-secondary space-y-1 leading-relaxed">
                    <p class="font-bold text-ink">Recommendation Letter Already Issued for Round {{ $currentRound }}</p>
                    <p>Only one Recommendation Letter may be issued per review round. A new letter becomes available once the researcher submits the next revision round and reviewers finish re-evaluation.</p>
                </div>
            @elseif (in_array($protocol->status->value, ['under_review', 'reviewing_revisions'], true))
                <div class="p-4 rounded-xl bg-surface-muted/70 text-xs text-ink-muted leading-relaxed">
                    Recommendation Letter generation unlocks only after all assigned ethics reviewers finish evaluating this protocol.
                </div>
            @else
                <div class="p-4 rounded-xl bg-surface-muted/70 text-xs text-ink-muted leading-relaxed">
                    Recommendation Letter generation is unavailable in the protocol's current stage.
                </div>
            @endif
        @else
            <form method="POST" action="{{ route('chair.protocols.recommendation_letter', $protocol) }}" class="space-y-5">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3.5">
                    <div class="md:col-span-2 lg:col-span-4">
                        <label for="rec-title" class="reo-label">Protocol Title on Letter</label>
                        <input
                            id="rec-title"
                            type="text"
                            name="title"
                            value="{{ old('title', $recommendationLetterForm['title'] ?? $protocol->study_title) }}"
                            class="reo-input"
                        >
                    </div>

                    <div>
                        <label for="rec-review-type" class="reo-label">Review Pathway Label</label>
                        @php $defaultRtLabel = old('review_type', $recommendationLetterForm['review_type'] ?? 'Expedited Review'); @endphp
                        <select id="rec-review-type" name="review_type" class="reo-select">
                            <option value="Exempt Review" @selected($defaultRtLabel === 'Exempt Review')>Exempt Review</option>
                            <option value="Expedited Review" @selected($defaultRtLabel === 'Expedited Review')>Expedited Review</option>
                            <option value="Full Board Review" @selected($defaultRtLabel === 'Full Board Review')>Full Board Review</option>
                        </select>
                    </div>

                    <div>
                        <label for="rec-num-sets" class="reo-label">Printed Sets Required</label>
                        <input
                            id="rec-num-sets"
                            type="text"
                            name="num_sets"
                            value="{{ old('num_sets', $recommendationLetterForm['num_sets'] ?? '2') }}"
                            placeholder="e.g. 2"
                            class="reo-input reo-tabular"
                        >
                    </div>

                    <div>
                        <label for="rec-envelope" class="reo-label">Envelope Color</label>
                        <input
                            id="rec-envelope"
                            type="text"
                            name="envelope_type"
                            value="{{ old('envelope_type', $recommendationLetterForm['envelope_type'] ?? 'Brown') }}"
                            placeholder="e.g., Brown, Blue, Red, White"
                            class="reo-input"
                        >
                        <p class="reo-help-text">Enter the color only (&ldquo;long expanded envelope&rdquo; is already printed on the form).</p>
                    </div>

                    <div>
                        <label for="rec-deadline" class="reo-label">Revision Deadline</label>
                        <input
                            id="rec-deadline"
                            type="date"
                            name="deadline"
                            value="{{ old('deadline') }}"
                            min="{{ now()->toDateString() }}"
                            class="reo-input reo-tabular"
                        >
                    </div>
                </div>

                {{-- Collapsible Ethics Checklists --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="reo-label mb-0">Standardized REO Ethics Review Checklists</span>
                        <button type="button" @click="toggleAll()" class="reo-btn reo-btn-secondary reo-btn-sm">
                            <span x-text="(sec1.length === 6 && sec2.length === 13) ? 'Clear All Items' : 'Check All Items'"></span>
                        </button>
                    </div>

                    {{-- Checklist Section 1: In the Protocol / Proposal --}}
                    <div class="rounded-xl overflow-hidden bg-surface-muted/65">
                        <button
                            type="button"
                            @click="openSection1 = !openSection1"
                            class="w-full px-4 py-3 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                        >
                            <span class="text-xs font-bold uppercase tracking-wider text-crimson">
                                1. In the Protocol / Proposal (<span class="reo-tabular" x-text="sec1.length"></span> / 6 selected)
                            </span>
                            <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openSection1 ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>
                        <div
                            x-show="openSection1"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-120"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            class="p-4 bg-surface-card border-t border-hairline-subtle grid grid-cols-1 md:grid-cols-2 gap-2"
                        >
                            @foreach ($protocolChecklist as $val => $label)
                                <label class="flex items-start gap-2.5 p-2.5 min-h-[44px] sm:min-h-[36px] rounded-md hover:bg-surface-50 cursor-pointer text-xs text-ink-secondary transition-colors duration-150">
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

                    {{-- Checklist Section 2: In the Informed Consent --}}
                    <div class="rounded-xl overflow-hidden bg-surface-muted/65">
                        <button
                            type="button"
                            @click="openSection2 = !openSection2"
                            class="w-full px-4 py-3 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                        >
                            <span class="text-xs font-bold uppercase tracking-wider text-crimson">
                                2. In the Informed Consent (<span class="reo-tabular" x-text="sec2.length"></span> / 13 selected)
                            </span>
                            <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openSection2 ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>
                        <div
                            x-show="openSection2"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-120"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            class="p-4 bg-surface-card border-t border-hairline-subtle grid grid-cols-1 md:grid-cols-2 gap-2"
                        >
                            @foreach ($consentChecklist as $val => $label)
                                <label class="flex items-start gap-2.5 p-2.5 min-h-[44px] sm:min-h-[36px] rounded-md hover:bg-surface-50 cursor-pointer text-xs text-ink-secondary transition-colors duration-150">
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

                    {{-- Checklist Section 3: Recommended Actions --}}
                    <div class="rounded-xl overflow-hidden bg-surface-muted/65">
                        <button
                            type="button"
                            @click="openSection3 = !openSection3"
                            class="w-full px-4 py-3 flex items-center justify-between text-left hover:bg-surface-muted transition-colors duration-150"
                        >
                            <span class="text-xs font-bold uppercase tracking-wider text-ink-secondary">
                                3. Recommended Actions (<span class="reo-tabular" x-text="actions.length"></span> / 2 selected)
                            </span>
                            <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openSection3 ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </button>
                        <div
                            x-show="openSection3"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-120"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                            class="p-4 bg-surface-card border-t border-hairline-subtle flex flex-col sm:flex-row gap-3"
                        >
                            @foreach ($recommendedActions as $val => $label)
                                <label class="flex items-start gap-2.5 p-2.5 min-h-[44px] sm:min-h-[36px] rounded-md hover:bg-surface-50 cursor-pointer text-xs text-ink-secondary transition-colors duration-150">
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

                <div>
                    <label for="rec-extra-notes" class="reo-label">Additional Review Notes / Specific Instructions</label>
                    <textarea
                        id="rec-extra-notes"
                        name="extra_notes"
                        rows="4"
                        placeholder="Include consolidated reviewer remarks, page references, or protocol adjustments..."
                        class="reo-textarea"
                    >{{ old('extra_notes', $recommendationLetterForm['extra_notes'] ?? '') }}</textarea>
                </div>

                <div class="space-y-3 pt-3 border-t border-hairline-subtle">
                    <label class="flex items-start gap-2.5 text-xs text-ink-secondary cursor-pointer leading-relaxed">
                        <input type="hidden" name="move_to_waiting_for_revision" value="0">
                        <input
                            type="checkbox"
                            name="move_to_waiting_for_revision"
                            value="1"
                            @checked($protocol->status->value !== 'approved')
                            class="mt-0.5 shrink-0 rounded border-hairline-strong accent-crimson focus:ring-crimson"
                        >
                        <span class="min-w-0 break-words">Transition protocol to <strong>Waiting for Revision</strong> and notify researcher upon letter generation</span>
                    </label>

                    <button type="submit" class="reo-btn reo-btn-primary w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150">
                        Generate &amp; Issue Recommendation Letter
                    </button>
                </div>
            </form>
        @endif
    </div>
</section>
