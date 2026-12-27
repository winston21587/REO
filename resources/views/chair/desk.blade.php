@php
    $tabLabels = [
        'awaiting_classification' => 'Awaiting Classification',
        'ready_for_chair_decision' => 'Ready for Chair Decision',
        'waiting_for_revision' => 'Waiting for Revision',
        'approved' => 'Approved',
        'disapproved' => 'Disapproved',
    ];
@endphp

<x-layouts.app title="Chair Signatory Desk" subtitle="Classify review pathways, deliberate on ethics evaluations, issue verdicts, and seal clearance certificates">
    <x-slot:actions>
        <a href="{{ route('chair.meetings.index') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
            </svg>
            <span class="hidden sm:inline">Board Meetings</span>
            <span class="sm:hidden">Meetings</span>
        </a>
    </x-slot:actions>

    <div class="space-y-5">
        {{-- Chair Signatory KPI Strip --}}
        <section class="reo-kpi-strip grid-cols-2 lg:grid-cols-4 gap-px bg-hairline-subtle">
            <a href="{{ route('chair.desk', ['tab' => 'awaiting_classification']) }}" class="reo-kpi-cell bg-surface-card hover:bg-surface-50 transition-colors duration-150 block">
                <p class="reo-kpi-label">To Classify</p>
                <p class="reo-kpi-value text-2xl mt-1 text-status-triage">{{ number_format((int) ($kpis['awaiting_classification'] ?? 0)) }}</p>
                <p class="text-xs text-ink-muted mt-0.5">Pending pathway assignment</p>
            </a>
            <a href="{{ route('chair.desk', ['tab' => 'ready_for_chair_decision']) }}" class="reo-kpi-cell bg-surface-card hover:bg-surface-50 transition-colors duration-150 block">
                <p class="reo-kpi-label">Ready for Verdict</p>
                <p class="reo-kpi-value text-2xl mt-1 text-crimson">{{ number_format((int) ($kpis['ready_for_decision'] ?? 0)) }}</p>
                <p class="text-xs text-ink-muted mt-0.5">Awaiting Chair deliberation</p>
            </a>
            <a href="{{ route('chair.desk', ['tab' => 'waiting_for_revision']) }}" class="reo-kpi-cell bg-surface-card hover:bg-surface-50 transition-colors duration-150 block">
                <p class="reo-kpi-label">In Revision</p>
                <p class="reo-kpi-value text-2xl mt-1 text-status-review">{{ number_format((int) ($kpis['waiting_for_revision'] ?? 0)) }}</p>
                <p class="text-xs text-ink-muted mt-0.5">Returned for modifications</p>
            </a>
            <a href="{{ route('chair.desk', ['tab' => 'approved']) }}" class="reo-kpi-cell bg-surface-card hover:bg-surface-50 transition-colors duration-150 block">
                <p class="reo-kpi-label">Approved Protocols</p>
                <p class="reo-kpi-value text-2xl mt-1 text-status-approved">{{ number_format((int) ($kpis['approved_total'] ?? 0)) }}</p>
                <p class="text-xs text-ink-muted reo-tabular mt-0.5">{{ number_format((int) ($kpis['approved_this_year'] ?? 0)) }} cleared in {{ now()->format('Y') }}</p>
            </a>
        </section>

        {{-- Stage Tabs & Unified Filter Bar --}}
        <div class="reo-card">
            <div class="reo-tabs px-4 no-scrollbar" role="tablist" aria-label="Chair signatory queues">
                @foreach ($deskTabs as $tabKey)
                    @php
                        $isActive = $activeTab === $tabKey;
                        $count = (int) ($tabCounts[$tabKey] ?? 0);
                        $label = $tabLabels[$tabKey] ?? ucwords(str_replace('_', ' ', $tabKey));
                    @endphp
                    <a
                        href="{{ route('chair.desk', array_filter(['tab' => $tabKey, 'search' => $search, 'review_type' => $reviewType])) }}"
                        role="tab"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        class="reo-tab {{ $isActive ? 'reo-tab-active' : '' }}"
                    >
                        <span>{{ $label }}</span>
                        <span class="reo-tabular text-xs font-bold {{ $isActive ? 'text-crimson' : 'text-ink-muted' }}">
                            ({{ number_format($count) }})
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="p-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                <form method="GET" action="{{ route('chair.desk') }}" class="flex flex-1 flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    <div class="relative flex-1 min-w-0 max-w-md">
                        <label for="chair-desk-search" class="sr-only">Search protocols</label>
                        <svg class="w-4 h-4 text-ink-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                        </svg>
                        <input
                            id="chair-desk-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search code, REO number, study title, researcher..."
                            class="reo-input pl-9"
                        >
                    </div>

                    <div class="sm:w-52">
                        <label for="chair-desk-rt" class="sr-only">Filter by review type</label>
                        <select id="chair-desk-rt" name="review_type" class="reo-select">
                            <option value="">All Review Types</option>
                            @foreach ($reviewTypes as $rt)
                                <option value="{{ $rt->value }}" @selected($reviewType === $rt->value)>{{ $rt->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm">Filter</button>

                    @if ($search !== '' || $reviewType !== '')
                        <a href="{{ route('chair.desk', ['tab' => $activeTab]) }}" class="reo-btn reo-btn-secondary reo-btn-sm">Reset</a>
                    @endif
                </form>

                <p class="text-xs text-ink-muted reo-tabular shrink-0">
                    Showing {{ $protocols->firstItem() ?? 0 }} to {{ $protocols->lastItem() ?? 0 }} of {{ number_format($protocols->total()) }} protocols
                </p>
            </div>
        </div>

        {{-- Dense 20-Row Signatory Ledger --}}
        <div class="reo-ledger-wrap">
            @if ($protocols->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No protocols in {{ $tabLabels[$activeTab] ?? 'this queue' }}"
                        description="Protocols routed to the Committee Chair for review classification, deliberation, or certificate issuance will appear here."
                    />
                </div>
            @else
                {{-- Desktop Signatory Ledger (5 balanced table-fixed columns, zero horizontal scroll) --}}
                <div class="hidden lg:block overflow-hidden">
                    <table class="reo-ledger-table w-full table-fixed">
                        <thead>
                            <tr>
                                <th class="reo-ledger-th w-[38%] px-3 xl:px-4">Protocol &amp; Investigator</th>
                                <th class="reo-ledger-th w-[14%] px-3 xl:px-4">Review Track</th>
                                <th class="reo-ledger-th w-[20%] px-3 xl:px-4">Evaluations / Clearance</th>
                                <th class="reo-ledger-th w-[14%] px-3 xl:px-4">Stage</th>
                                <th class="reo-ledger-th w-[14%] px-3 xl:px-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($protocols as $protocol)
                                @php
                                    $totalRev = $protocol->reviewerAssignments->count();
                                    $doneRev = $protocol->reviewerAssignments->where('status', 'completed')->count();
                                    $hasCert = $protocol->officialDocuments->contains(fn ($d) => $d->role_scope->value === 'clearance_certificate');
                                    $isSelected = $selectedProtocolId === $protocol->id;
                                    $ctaLabel = match ($activeTab) {
                                        'awaiting_classification' => 'Classify',
                                        'ready_for_chair_decision' => 'Deliberate',
                                        'approved' => $hasCert ? 'Clearance' : 'Issue Cert',
                                        default => 'Open Desk',
                                    };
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
                                                href="{{ route('chair.protocols.show', $protocol) }}"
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
                                        @if ($activeTab === 'approved')
                                            <span class="reo-status {{ $hasCert ? 'reo-status-approved' : 'reo-status-triage' }} !text-[11px] block truncate">
                                                {{ $hasCert ? 'Certificate Sealed' : 'Pending Certificate' }}
                                            </span>
                                            @if ($protocol->expires_at)
                                                <p class="text-ink-muted reo-tabular mt-0.5 truncate">Valid until {{ $protocol->expires_at->format('M d, Y') }}</p>
                                            @endif
                                        @elseif ($totalRev > 0)
                                            <span class="font-semibold text-ink reo-tabular block truncate">{{ $doneRev }}/{{ $totalRev }} evaluations</span>
                                        @else
                                            <span class="text-ink-muted block truncate">{{ $protocol->review_type->value === 'exempt' ? 'Exempt direct track' : 'No reviewers assigned' }}</span>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <div class="[&_.reo-status]:!whitespace-normal [&_.reo-status]:leading-snug">
                                            <x-ui.status-badge :status="$protocol->status" />
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 text-right align-middle">
                                        <a
                                            href="{{ route('chair.protocols.show', $protocol) }}"
                                            class="reo-btn {{ in_array($activeTab, ['awaiting_classification', 'ready_for_chair_decision'], true) || ($activeTab === 'approved' && ! $hasCert) ? 'reo-btn-primary' : 'reo-btn-secondary' }} reo-btn-sm !px-2.5 transition-colors duration-150"
                                        >
                                            {{ $ctaLabel }}
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Cards --}}
                <div class="lg:hidden divide-y divide-hairline-subtle">
                    @foreach ($protocols as $protocol)
                        @php
                            $hasCertMobile = $protocol->officialDocuments->contains(fn ($d) => $d->role_scope->value === 'clearance_certificate');
                            $mobileCtaLabel = match ($activeTab) {
                                'awaiting_classification' => 'Classify Protocol',
                                'ready_for_chair_decision' => 'Open Deliberation',
                                'approved' => $hasCertMobile ? 'View Clearance' : 'Issue Certificate',
                                default => 'Open Deliberation Workspace',
                            };
                        @endphp
                        <div class="reo-ledger-mobile-card space-y-3">
                            <div class="space-y-1.5">
                                <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                    <span class="reo-code">{{ $protocol->display_code }}</span>
                                    <x-ui.status-badge :status="$protocol->status" />
                                </div>
                                <a href="{{ route('chair.protocols.show', $protocol) }}" class="block font-semibold text-ink text-sm leading-snug break-words hover:text-crimson transition-colors duration-150">
                                    {{ $protocol->study_title }}
                                </a>
                                <p class="text-xs text-ink-muted">
                                    {{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs pt-2 border-t border-hairline-subtle">
                                <div>
                                    <span class="text-ink-muted block">Review Pathway</span>
                                    <span class="font-semibold text-ink">{{ $protocol->review_type->label() }}</span>
                                </div>
                                <div>
                                    <span class="text-ink-muted block">Updated</span>
                                    <span class="font-semibold text-ink reo-tabular">{{ $protocol->updated_at?->format('M d, Y') }}</span>
                                </div>
                            </div>

                            <a href="{{ route('chair.protocols.show', $protocol) }}" class="reo-btn reo-btn-primary reo-btn-sm w-full">
                                {{ $mobileCtaLabel }}
                            </a>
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
