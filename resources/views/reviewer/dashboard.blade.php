@php
    $decisionMeta = static function (?string $decision): array {
        return match ($decision) {
            'approved' => ['label' => 'Approved', 'class' => 'reo-status-approved'],
            'minor_modifications' => ['label' => 'Minor Modifications', 'class' => 'reo-status-triage'],
            'major_modifications' => ['label' => 'Major Modifications', 'class' => 'reo-status-action'],
            'disapproved' => ['label' => 'Disapproved', 'class' => 'reo-status-action'],
            default => ['label' => 'Completed', 'class' => 'reo-status-approved'],
        };
    };

    $tabs = [
        'active' => ['label' => 'Active Queue', 'count' => (int) ($tabCounts['active'] ?? 0)],
        'completed' => ['label' => 'Completed', 'count' => (int) ($tabCounts['completed'] ?? 0)],
        'all' => ['label' => 'All Assignments', 'count' => (int) ($tabCounts['all'] ?? 0)],
    ];
@endphp

<x-layouts.app
    title="Reviewer Dashboard"
    subtitle="Evaluate assigned ethics protocols and track your completed committee assessments."
>
    <x-slot:actions>
        <a href="{{ route('reviewer.meetings.index') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            </svg>
            <span class="hidden sm:inline">Board Meetings</span>
            <span class="sm:hidden">Meetings</span>
        </a>
    </x-slot:actions>

    <div class="space-y-6">
        @if($isBlind)
            <div role="status" class="rounded-xl bg-crimson-50/80 p-4">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 shrink-0 text-crimson">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h2 class="text-sm font-bold text-ink">Blind Evaluation Active (SOP 4.3)</h2>
                        <p class="mt-1 text-sm text-ink-secondary">
                            Researcher names, affiliations, Curriculum Vitae, and Official Receipts are masked across your portal to preserve independent double-blind review integrity.
                        </p>
                    </div>
                </div>
            </div>
        @endif

        {{-- Summary KPI Strip --}}
        <div class="reo-kpi-strip grid-cols-1 sm:grid-cols-3 gap-px bg-hairline-subtle">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Active Assignments</div>
                <div class="reo-kpi-value mt-1 text-2xl {{ ($tabCounts['active'] ?? 0) > 0 ? 'text-crimson' : 'text-ink' }}">
                    {{ number_format((int) ($tabCounts['active'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Protocols awaiting your submitted evaluation</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Completed Reviews</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-approved">
                    {{ number_format((int) ($tabCounts['completed'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Locked evaluations transmitted to the Chair</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Assigned</div>
                <div class="reo-kpi-value mt-1 text-2xl text-ink">
                    {{ number_format((int) ($tabCounts['all'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">
                    @if($reviewerProfile && $reviewerProfile->expertise)
                        Expertise: {{ \Illuminate\Support\Str::limit($reviewerProfile->expertise, 48) }}
                    @else
                        All historical and current protocol assignments
                    @endif
                </p>
            </div>
        </div>

        {{-- Unified Ledger Panel --}}
        <div class="reo-ledger-wrap">
            <div class="flex flex-col gap-3 border-b border-hairline px-4 pt-3 lg:flex-row lg:items-end lg:justify-between">
                <nav class="reo-tabs border-b-0 no-scrollbar" aria-label="Assignment queue tabs">
                    @foreach($tabs as $key => $tab)
                        @php
                            $isActive = $activeTab === $key;
                        @endphp
                        <a
                            href="{{ route('reviewer.dashboard', array_filter(['tab' => $key, 'search' => $search !== '' ? $search : null])) }}"
                            class="reo-tab {{ $isActive ? 'reo-tab-active' : '' }}"
                            @if($isActive) aria-current="page" @endif
                        >
                            <span>{{ $tab['label'] }}</span>
                            <span class="reo-tabular rounded bg-surface-muted px-1.5 py-0.5 text-xs font-bold {{ $isActive ? 'text-crimson' : 'text-ink-muted' }}">
                                {{ $tab['count'] }}
                            </span>
                        </a>
                    @endforeach
                </nav>

                <form method="GET" action="{{ route('reviewer.dashboard') }}" class="flex flex-wrap sm:flex-nowrap w-full items-center gap-2 pb-3 lg:w-auto">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    <div class="relative min-w-0 flex-1 lg:w-72">
                        <label for="reviewer-search" class="sr-only">Search assigned protocols</label>
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
                        </svg>
                        <input
                            id="reviewer-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="{{ $isBlind ? 'Search protocol code or title...' : 'Search code, title, or researcher...' }}"
                            class="reo-input pl-9"
                        >
                    </div>
                    <button type="submit" class="reo-btn reo-btn-secondary shrink-0">Search</button>
                    @if($search !== '')
                        <a href="{{ route('reviewer.dashboard', ['tab' => $activeTab]) }}" class="reo-btn reo-btn-ghost shrink-0">Reset</a>
                    @endif
                </form>
            </div>

            @if($assignments->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        :title="$search !== '' ? 'No matching assignments' : 'No protocols in this queue'"
                        :description="$search !== ''
                            ? 'No assigned protocols matched your current search criteria. Try clearing the search filter.'
                            : ($activeTab === 'active'
                                ? 'You have no pending protocols awaiting evaluation right now.'
                                : 'No protocol review assignments were recorded under this view.')"
                    >
                        @if($search !== '')
                            <a href="{{ route('reviewer.dashboard', ['tab' => $activeTab]) }}" class="reo-btn reo-btn-secondary">
                                Clear Search
                            </a>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Desktop Dense Ledger Table --}}
                <div class="reo-ledger-scroll hidden lg:block">
                    <table class="reo-ledger-table">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th">Protocol Code</th>
                                <th scope="col" class="reo-ledger-th">Study Title</th>
                                @if(! $isBlind)
                                    <th scope="col" class="reo-ledger-th">Researcher</th>
                                @endif
                                <th scope="col" class="reo-ledger-th">Review Track</th>
                                <th scope="col" class="reo-ledger-th">Protocol Status</th>
                                <th scope="col" class="reo-ledger-th">My Evaluation</th>
                                <th scope="col" class="reo-ledger-th text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($assignments as $assignment)
                                @php
                                    $protocol = $assignment->protocol;
                                    if (! $protocol) {
                                        continue;
                                    }
                                    $isCompleted = $assignment->isCompleted();
                                    $decision = $decisionMeta($assignment->decision);
                                    $isReviewable = in_array($protocol->status?->value, ['under_review', 'reviewing_revisions'], true);
                                    $canEvaluate = ! $isCompleted && $isReviewable;
                                @endphp
                                <tr class="reo-ledger-row">
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <div class="flex flex-col items-start gap-1">
                                            <span class="reo-code">{{ $protocol->display_code }}</span>
                                            @if((int) $protocol->current_revision_round > 0)
                                                <span class="reo-tabular text-xs font-medium text-ink-muted">
                                                    Revision Round {{ $protocol->current_revision_round }}
                                                </span>
                                            @else
                                                <span class="text-xs text-ink-muted">Initial Review</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td max-w-md">
                                        <a
                                            href="{{ route('reviewer.protocols.show', $protocol) }}"
                                            class="block truncate font-semibold text-ink hover:text-crimson"
                                            title="{{ $protocol->study_title }}"
                                        >
                                            {{ $protocol->study_title }}
                                        </a>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-ink-muted">
                                            <span>{{ $protocol->project_type ?: 'Research Study' }}</span>
                                            @if($protocol->research_type)
                                                <span aria-hidden="true">&middot;</span>
                                                <span>{{ $protocol->research_type }}</span>
                                            @endif
                                            <span aria-hidden="true">&middot;</span>
                                            <span class="reo-tabular">Updated {{ $assignment->updated_at?->format('M d, Y') }}</span>
                                        </div>
                                    </td>
                                    @if(! $isBlind)
                                        <td class="reo-ledger-td">
                                            <div class="font-medium text-ink">
                                                {{ $protocol->researcher?->user?->full_name ?? 'Unavailable' }}
                                            </div>
                                            @if($protocol->researcher?->resolved_college_name)
                                                <div class="max-w-[200px] truncate text-xs text-ink-muted" title="{{ $protocol->researcher->resolved_college_name }}">
                                                    {{ $protocol->researcher->resolved_college_name }}
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="reo-ledger-td whitespace-nowrap text-sm font-medium text-ink-secondary">
                                        {{ $protocol->review_type?->label() ?? 'Unassigned' }}
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <x-ui.status-badge :status="$protocol->status" />
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        @if($isCompleted)
                                            <div class="flex flex-col items-start gap-0.5">
                                                <span class="reo-status {{ $decision['class'] }}">{{ $decision['label'] }}</span>
                                                @if($assignment->completed_at)
                                                    <span class="reo-tabular text-xs text-ink-muted">
                                                        Locked {{ $assignment->completed_at->format('M d, Y') }}
                                                    </span>
                                                @endif
                                            </div>
                                        @elseif($isReviewable)
                                            <span class="reo-status reo-status-triage">Pending Review</span>
                                        @else
                                            <span class="reo-status reo-status-neutral">Closed</span>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap text-right">
                                        <a
                                            href="{{ route('reviewer.protocols.show', $protocol) }}"
                                            class="reo-btn reo-btn-sm {{ $canEvaluate ? 'reo-btn-primary' : 'reo-btn-secondary' }}"
                                        >
                                            {{ $canEvaluate ? 'Evaluate' : 'Open Record' }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Responsive Ledger Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach($assignments as $assignment)
                        @php
                            $protocol = $assignment->protocol;
                            if (! $protocol) {
                                continue;
                            }
                            $isCompleted = $assignment->isCompleted();
                            $decision = $decisionMeta($assignment->decision);
                            $isReviewable = in_array($protocol->status?->value, ['under_review', 'reviewing_revisions'], true);
                            $canEvaluate = ! $isCompleted && $isReviewable;
                        @endphp
                        <div class="reo-ledger-mobile-card space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="reo-code">{{ $protocol->display_code }}</span>
                                <x-ui.status-badge :status="$protocol->status" />
                            </div>

                            <div class="min-w-0">
                                <a
                                    href="{{ route('reviewer.protocols.show', $protocol) }}"
                                    class="block text-sm font-semibold text-ink leading-snug break-words hover:text-crimson transition-colors duration-150"
                                >
                                    {{ $protocol->study_title }}
                                </a>
                                <p class="mt-1 text-xs text-ink-muted">
                                    {{ $protocol->review_type?->label() ?? 'Unassigned' }}
                                    @if((int) $protocol->current_revision_round > 0)
                                        &middot; Revision Round {{ $protocol->current_revision_round }}
                                    @else
                                        &middot; Initial Review
                                    @endif
                                </p>
                            </div>

                            @if(! $isBlind)
                                <div class="text-xs text-ink-secondary">
                                    <span class="font-semibold text-ink-muted">Researcher:</span>
                                    {{ $protocol->researcher?->user?->full_name ?? 'Unavailable' }}
                                    @if($protocol->researcher?->resolved_college_name)
                                        ({{ $protocol->researcher->resolved_college_name }})
                                    @endif
                                </div>
                            @endif

                            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-hairline-subtle pt-2.5">
                                <div>
                                    @if($isCompleted)
                                        <span class="reo-status {{ $decision['class'] }}">{{ $decision['label'] }}</span>
                                        @if($assignment->completed_at)
                                            <span class="reo-tabular ml-2 text-xs text-ink-muted">{{ $assignment->completed_at->format('M d, Y') }}</span>
                                        @endif
                                    @elseif($isReviewable)
                                        <span class="reo-status reo-status-triage">Pending Review</span>
                                    @else
                                        <span class="reo-status reo-status-neutral">Closed</span>
                                    @endif
                                </div>
                                <a
                                    href="{{ route('reviewer.protocols.show', $protocol) }}"
                                    class="reo-btn reo-btn-sm {{ $canEvaluate ? 'reo-btn-primary' : 'reo-btn-secondary' }}"
                                >
                                    {{ $canEvaluate ? 'Evaluate' : 'Open Record' }}
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if($assignments->hasPages())
                    <div class="border-t border-hairline-subtle px-4 py-3">
                        {{ $assignments->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-layouts.app>
