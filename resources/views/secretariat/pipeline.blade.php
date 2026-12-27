@php
    $tabLabels = [
        'awaiting_hardcopy' => 'Awaiting Hardcopy',
        'awaiting_classification' => 'Awaiting Classification',
        'needs_reviewer' => 'Needs Reviewer',
        'under_review' => 'Under Review',
        'revision_submitted' => 'Revision Pre-Check',
        'reviewing_revisions' => 'Reviewing Revisions',
        'ready_for_chair_decision' => 'Ready for Chair',
        'approved' => 'Approved',
        'disapproved' => 'Disapproved',
    ];
@endphp

<x-layouts.app title="Protocol Pipeline Ledger" subtitle="Track active protocols across non-overlapping operational stages from hardcopy receipt through clearance">
    <x-slot:actions>
        <a
            href="{{ route('secretariat.intake') }}"
            class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150"
            aria-label="Intake Queue"
            title="Intake Queue"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 13.5h3.86a2.25 2.25 0 0 1 2.012 1.244l.256.512a2.25 2.25 0 0 0 2.013 1.244h3.218a2.25 2.25 0 0 0 2.013-1.244l.256-.512a2.25 2.25 0 0 1 2.013-1.244h3.859m-19.5.338V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18v-4.162c0-.224-.034-.447-.1-.661L19.24 5.338a2.25 2.25 0 0 0-2.15-1.588H6.911a2.25 2.25 0 0 0-2.15 1.588L2.35 13.177a2.25 2.25 0 0 0-.1.661Z" />
            </svg>
            <span class="hidden sm:inline">Intake Queue</span>
        </a>
        <a
            href="{{ route('secretariat.analytics') }}"
            class="hidden sm:inline-flex reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150"
            aria-label="Analytics"
            title="Analytics"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
            </svg>
            <span>Analytics</span>
        </a>
    </x-slot:actions>

    <div class="space-y-5">
        {{-- Unified Non-Overlapping Stage Tabs & Filter Bar (All 9 Stages Simultaneously Viewable) --}}
        <div class="reo-card">
            <div
                class="px-4 py-3 border-b border-hairline-subtle bg-surface-50/70 flex flex-wrap items-center gap-1.5"
                role="tablist"
                aria-label="Protocol pipeline stages"
            >
                @foreach ($pipelineTabs as $stage)
                    @php
                        $isActive = $activeTab === $stage;
                        $count = (int) ($tabCounts[$stage] ?? 0);
                        $label = $tabLabels[$stage] ?? ucwords(str_replace('_', ' ', $stage));
                    @endphp
                    <a
                        href="{{ route('secretariat.pipeline', array_filter(['tab' => $stage, 'search' => $search, 'review_type' => $reviewType])) }}"
                        role="tab"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        @class([
                            'inline-flex items-center gap-1.5 min-h-[40px] sm:min-h-[36px] px-3 py-1.5 rounded-lg text-xs sm:text-[13px] font-semibold leading-tight transition-[background-color,color,box-shadow,transform] duration-150 reo-ease-out active:scale-[0.985]',
                            'bg-crimson text-white shadow-ledger-2xs' => $isActive,
                            'bg-surface-card text-ink-secondary hover:bg-surface-muted hover:text-ink ring-1 ring-inset ring-hairline' => ! $isActive,
                        ])
                    >
                        <span>{{ $label }}</span>
                        <span
                            @class([
                                'inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-md text-[11px] font-bold reo-tabular',
                                'bg-white/20 text-white' => $isActive,
                                'bg-surface-muted text-ink-muted' => ! $isActive && $count === 0,
                                'bg-crimson-50 text-crimson' => ! $isActive && $count > 0,
                            ])
                        >
                            {{ number_format($count) }}
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <form method="GET" action="{{ route('secretariat.pipeline') }}" class="flex flex-1 flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    <div class="relative flex-1 min-w-0 max-w-md">
                        <label for="pipeline-search" class="sr-only">Search pipeline</label>
                        <svg class="w-4 h-4 text-ink-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                        </svg>
                        <input
                            id="pipeline-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search code, REO number, study title, researcher..."
                            class="reo-input pl-9"
                        >
                    </div>

                    <div class="sm:w-52">
                        <label for="pipeline-review-type" class="sr-only">Filter by review type</label>
                        <select id="pipeline-review-type" name="review_type" class="reo-select">
                            <option value="">All Review Types</option>
                            @foreach ($reviewTypes as $rt)
                                <option value="{{ $rt->value }}" @selected($reviewType === $rt->value)>
                                    {{ $rt->label() }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] transition-colors duration-150">Apply</button>

                    @if ($search !== '' || $reviewType !== '')
                        <a href="{{ route('secretariat.pipeline', ['tab' => $activeTab]) }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">Reset</a>
                    @endif
                </form>

                <p class="text-xs text-ink-muted reo-tabular shrink-0">
                    Showing {{ $protocols->firstItem() ?? 0 }} to {{ $protocols->lastItem() ?? 0 }} of {{ number_format($protocols->total()) }} protocols
                </p>
            </div>
        </div>

        {{-- Dense 20-Row Operational Pipeline Ledger --}}
        <div class="reo-ledger-wrap">
            @if ($protocols->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No protocols in {{ $tabLabels[$activeTab] ?? 'this stage' }}"
                        description="Switch stage tabs above or clear your active search and review type filters."
                    />
                </div>
            @else
                {{-- Desktop Ledger (5 balanced table-fixed columns, zero horizontal scroll) --}}
                <div class="hidden lg:block overflow-hidden">
                    <table class="reo-ledger-table w-full table-fixed">
                        <thead>
                            <tr>
                                <th class="reo-ledger-th w-[36%] px-3 xl:px-4">Protocol &amp; Investigator</th>
                                <th class="reo-ledger-th w-[14%] px-3 xl:px-4">Review Track</th>
                                <th class="reo-ledger-th w-[20%] px-3 xl:px-4">Reviewers / Progress</th>
                                <th class="reo-ledger-th w-[14%] px-3 xl:px-4">Stage</th>
                                <th class="reo-ledger-th w-[16%] px-3 xl:px-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($protocols as $protocol)
                                @php
                                    $totalRev = $protocol->reviewerAssignments->count();
                                    $doneRev = $protocol->reviewerAssignments->where('status', 'completed')->count();
                                    $isSelected = $selectedProtocolId === $protocol->id;
                                    $latestAppt = $protocol->appointments->first();
                                @endphp
                                <tr class="reo-ledger-row transition-colors duration-150 {{ $isSelected ? 'bg-crimson-50' : '' }}">
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 min-w-0">
                                                <span class="reo-code shrink-0">{{ $protocol->display_code }}</span>
                                                <span class="text-xs text-ink-muted reo-tabular" title="{{ $protocol->updated_at?->format('M d, Y g:i A') }}">
                                                    {{ $protocol->updated_at?->format('M d') }}
                                                </span>
                                                @if ($protocol->current_revision_round > 0)
                                                    <span class="text-[11px] font-semibold text-crimson reo-tabular">
                                                        Rev {{ $protocol->current_revision_round }}
                                                    </span>
                                                @endif
                                            </div>
                                            <a
                                                href="{{ route('secretariat.protocols.show', $protocol) }}"
                                                class="mt-1 line-clamp-1 font-medium text-ink hover:text-crimson transition-colors duration-150 text-sm leading-snug"
                                                title="{{ $protocol->study_title }}"
                                            >
                                                {{ $protocol->study_title }}
                                            </a>
                                            <p class="mt-0.5 text-xs text-ink-muted truncate" title="{{ $protocol->researcher?->user?->full_name }} ({{ $protocol->researcher?->resolved_college_name }})">
                                                {{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}
                                                @if ($protocol->researcher?->resolved_college_name)
                                                    &middot; {{ $protocol->researcher->resolved_college_name }}
                                                @endif
                                            </p>
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle text-xs font-semibold text-ink-secondary">
                                        <span class="block truncate" title="{{ $protocol->review_type->label() }}">
                                            {{ $protocol->review_type->label() }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle text-xs text-ink-secondary">
                                        @if ($activeTab === 'awaiting_hardcopy')
                                            @if ($latestAppt?->appointment_date)
                                                <span class="font-medium text-ink reo-tabular block truncate">Drop-off: {{ $latestAppt->appointment_date->format('M d, Y') }}</span>
                                            @else
                                                <span class="text-ink-muted block truncate">No date scheduled</span>
                                            @endif
                                        @elseif ($totalRev > 0)
                                            <span class="font-semibold text-ink reo-tabular block">{{ $doneRev }}/{{ $totalRev }} completed</span>
                                            <p class="text-ink-muted truncate mt-0.5" title="{{ $protocol->reviewerAssignments->map(fn($a) => $a->reviewer?->full_name)->filter()->join(', ') }}">
                                                {{ $protocol->reviewerAssignments->map(fn($a) => $a->reviewer?->full_name)->filter()->join(', ') }}
                                            </p>
                                        @else
                                            <span class="text-ink-muted block truncate">No reviewers assigned</span>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <div class="[&_.reo-status]:!whitespace-normal [&_.reo-status]:leading-snug">
                                            <x-ui.status-badge :status="$protocol->status" />
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 text-right align-middle">
                                        <div class="inline-flex flex-col items-end gap-1">
                                            @if ($activeTab === 'awaiting_hardcopy')
                                                <form
                                                    method="POST"
                                                    action="{{ route('secretariat.protocols.hardcopy', $protocol) }}"
                                                    x-data
                                                    @submit.prevent="window.reoConfirm({
                                                        title: 'Confirm Hardcopy Receipt',
                                                        message: 'Log physical hardcopy receipt for {{ addslashes($protocol->display_code) }}? This will advance the protocol to Committee Chair classification.',
                                                        confirmText: 'Log Hardcopy Received',
                                                        variant: 'success'
                                                    }).then(ok => { if (ok) $el.submit(); })"
                                                >
                                                    @csrf
                                                    <button type="submit" class="reo-btn reo-btn-success reo-btn-sm !px-2.5 text-xs transition-colors duration-150">
                                                        Log Hardcopy
                                                    </button>
                                                </form>
                                                <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="text-xs font-semibold text-ink-secondary hover:text-crimson transition-colors duration-150">
                                                    Open workspace
                                                </a>
                                            @else
                                                <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">
                                                    Workspace
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile / Tablet Cards --}}
                <div class="lg:hidden divide-y divide-hairline-subtle">
                    @foreach ($protocols as $protocol)
                        @php
                            $totalRev = $protocol->reviewerAssignments->count();
                            $doneRev = $protocol->reviewerAssignments->where('status', 'completed')->count();
                        @endphp
                        <div class="reo-ledger-mobile-card space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-x-2.5 gap-y-1">
                                <span class="reo-code">{{ $protocol->display_code }}</span>
                                <x-ui.status-badge :status="$protocol->status" />
                            </div>

                            <div class="min-w-0 space-y-1">
                                <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="block font-semibold text-ink text-sm leading-snug break-words hover:text-crimson transition-colors duration-150">
                                    {{ $protocol->study_title }}
                                </a>
                                <p class="text-xs text-ink-muted break-words">
                                    {{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}
                                    @if ($protocol->researcher?->resolved_college_name)
                                        &middot; {{ $protocol->researcher->resolved_college_name }}
                                    @endif
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-3 text-xs p-3 rounded-xl bg-surface-muted/75">
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Review Type</span>
                                    <span class="font-medium text-ink block mt-0.5 break-words">{{ $protocol->review_type->label() }}</span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Reviewers</span>
                                    <span class="font-medium text-ink reo-tabular block mt-0.5">{{ $totalRev > 0 ? "{$doneRev} / {$totalRev} done" : 'Unassigned' }}</span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Updated</span>
                                    <span class="font-medium text-ink reo-tabular block mt-0.5">{{ $protocol->updated_at?->format('M d, Y') }}</span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Revision Round</span>
                                    <span class="font-medium text-ink reo-tabular block mt-0.5">{{ $protocol->current_revision_round }}</span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                @if ($activeTab === 'awaiting_hardcopy')
                                    <form
                                        method="POST"
                                        action="{{ route('secretariat.protocols.hardcopy', $protocol) }}"
                                        class="flex-1"
                                        x-data
                                        @submit.prevent="window.reoConfirm({
                                            title: 'Confirm Hardcopy Receipt',
                                            message: 'Log physical hardcopy receipt for {{ addslashes($protocol->display_code) }}? This will advance the protocol to Committee Chair classification.',
                                            confirmText: 'Log Hardcopy Received',
                                            variant: 'success'
                                        }).then(ok => { if (ok) $el.submit(); })"
                                    >
                                        @csrf
                                        <button type="submit" class="reo-btn reo-btn-success reo-btn-sm w-full min-h-[44px] transition-colors duration-150">
                                            Log Hardcopy
                                        </button>
                                    </form>
                                @endif
                                <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150">
                                    Open Workspace
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($protocols->hasPages())
                    <div class="px-4 py-3 border-t border-hairline-subtle bg-surface-50">
                        {{ $protocols->links() }}
                    </div>
                @endif
            @endif
        </div>
    </div>
</x-layouts.app>
