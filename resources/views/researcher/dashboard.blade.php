@php
    $stages = [
        1 => 'Intake',
        2 => 'Ethics Review',
        3 => 'Revisions',
        4 => 'Clearance',
    ];
    $hourly = $quotaStatus['hourly'] ?? ['remaining' => 10, 'limit' => 10];
    $daily = $quotaStatus['daily'] ?? ['remaining' => 30, 'limit' => 30];
@endphp

<x-layouts.app
    title="My Research Protocols"
    subtitle="Monitor ethics review progress, act on committee directives, and track official ethics clearance claiming"
>
    <x-slot:actions>
        <a href="{{ route('researcher.protocols.create') }}" class="reo-btn reo-btn-primary reo-btn-sm">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span class="hidden sm:inline">Submit Protocol</span>
            <span class="sm:hidden">Submit</span>
        </a>
    </x-slot:actions>

    <div class="space-y-6">
        {{-- Top Tabular KPI Summary Strip (Single Source of Metric Truth) --}}
        <section class="reo-kpi-strip grid-cols-2 lg:grid-cols-4 gap-px bg-hairline-subtle" aria-label="Protocol summary metrics">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Active</div>
                <div class="reo-kpi-value text-2xl sm:text-3xl mt-1">{{ (int) ($kpis['active'] ?? 0) }}</div>
                <p class="text-xs text-ink-muted mt-0.5">In intake, review, or revision</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Action Required</div>
                <div class="reo-kpi-value text-2xl sm:text-3xl mt-1 {{ ($kpis['actionRequired'] ?? 0) > 0 ? '!text-status-action' : '' }}">
                    {{ (int) ($kpis['actionRequired'] ?? 0) }}
                </div>
                <p class="text-xs text-ink-muted mt-0.5">Needs your response or file update</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Approved</div>
                <div class="reo-kpi-value text-2xl sm:text-3xl mt-1 !text-status-approved">
                    {{ (int) ($kpis['approved'] ?? 0) }}
                </div>
                <p class="text-xs text-ink-muted mt-0.5">Ethics clearance granted</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Submitted</div>
                <div class="reo-kpi-value text-2xl sm:text-3xl mt-1">{{ (int) ($kpis['total'] ?? 0) }}</div>
                <p class="text-xs text-ink-muted mt-0.5 reo-tabular">
                    Quota: {{ $hourly['remaining'] }}/{{ $hourly['limit'] }} hr, {{ $daily['remaining'] }}/{{ $daily['limit'] }} day
                </p>
            </div>
        </section>

        {{-- Unified Search & Status Filter Bar --}}
        <form method="GET" action="{{ route('researcher.dashboard') }}" class="reo-card p-4">
            <div class="flex flex-col md:flex-row md:items-end gap-3">
                <div class="flex-1 min-w-0">
                    <label for="dashboard_q" class="reo-label">Search Protocols</label>
                    <input
                        id="dashboard_q"
                        name="q"
                        type="search"
                        value="{{ $filters['q'] ?? '' }}"
                        placeholder="Search by study title, protocol code, REO code, or category"
                        class="reo-input"
                    >
                </div>

                <div class="w-full md:w-64 shrink-0">
                    <label for="dashboard_status" class="reo-label">Workflow Stage</label>
                    <select id="dashboard_status" name="status" class="reo-select">
                        @foreach ($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? 'all') === $value)>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="submit" class="reo-btn reo-btn-primary flex-1 sm:flex-none">Apply Filter</button>
                    @if (($filters['q'] ?? '') !== '' || ($filters['status'] ?? 'all') !== 'all')
                        <a href="{{ route('researcher.dashboard') }}" class="reo-btn reo-btn-secondary flex-1 sm:flex-none">Reset</a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Protocol Ledger Cards --}}
        @if ($protocols->isEmpty())
            <div class="reo-card">
                <x-ui.empty-state
                    :title="($filters['q'] ?? '') !== '' || ($filters['status'] ?? 'all') !== 'all' ? 'No protocols match your filter' : 'No research protocols submitted yet'"
                    :description="($filters['q'] ?? '') !== '' || ($filters['status'] ?? 'all') !== 'all' ? 'Try adjusting your search keywords or selecting All Protocols.' : 'Start a new submission with our 3-step offline-resilient wizard. Your form and files save automatically on this device.'"
                >
                    @if (($filters['q'] ?? '') !== '' || ($filters['status'] ?? 'all') !== 'all')
                        <a href="{{ route('researcher.dashboard') }}" class="reo-btn reo-btn-secondary">Clear Filters</a>
                    @else
                        <a href="{{ route('researcher.protocols.create') }}" class="reo-btn reo-btn-primary">
                            Start New Protocol Submission
                        </a>
                    @endif
                </x-ui.empty-state>
            </div>
        @else
            <div class="space-y-4">
                @foreach ($protocols as $protocol)
                    @php
                        $stage = $protocol->status->stageNumber();
                        $isApproved = $protocol->status->value === 'approved';
                        $isDisapproved = $protocol->status->value === 'disapproved';
                        $action = $nextActions[$protocol->id] ?? [
                            'tone' => 'info',
                            'requires_action' => false,
                            'label' => $protocol->status->label(),
                            'summary' => 'Open your protocol workspace to inspect files and timeline details.',
                            'cta_label' => 'Open Workspace',
                            'cta_url' => route('researcher.protocols.show', $protocol),
                        ];

                        $calloutStyles = match ($action['tone']) {
                            'danger' => 'bg-rose-50/80 text-ink',
                            'warning' => 'bg-amber-50/80 text-ink',
                            'success' => 'bg-emerald-50/75 text-ink',
                            default => 'bg-surface-muted/75 text-ink',
                        };

                        $calloutLabelClass = match ($action['tone']) {
                            'danger' => 'text-status-action',
                            'warning' => 'text-status-triage',
                            'success' => 'text-status-approved',
                            default => 'text-ink-muted',
                        };
                    @endphp

                    <article class="reo-card overflow-hidden transition-colors duration-150">
                        {{-- Card Header: Code, Title, Flat Status --}}
                        <div class="p-4 sm:p-5 space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                                        <span class="reo-code">{{ $protocol->display_code }}</span>
                                        <x-ui.status-badge :status="$protocol->status" />
                                        @if ($protocol->review_type->value !== 'unassigned')
                                            <span class="text-xs font-medium text-ink-secondary">
                                                {{ $protocol->review_type->label() }}
                                            </span>
                                        @endif
                                    </div>

                                    <h2 class="font-heading text-base sm:text-lg font-bold text-ink leading-snug break-words">
                                        <a href="{{ route('researcher.protocols.show', $protocol) }}" class="hover:text-crimson transition-colors duration-150">
                                            {{ $protocol->study_title }}
                                        </a>
                                    </h2>

                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-ink-muted reo-tabular">
                                        <span>{{ $protocol->project_type }}: {{ $protocol->category_name_snapshot }}</span>
                                        <span>Fee: PHP {{ number_format((float) $protocol->category_fee_snapshot, 2) }}</span>
                                        <span>Submitted: {{ $protocol->created_at?->format('M d, Y') }}</span>
                                        <span>Updated: {{ $protocol->updated_at?->format('M d, Y') }}</span>
                                    </div>
                                </div>

                                <div class="shrink-0 flex items-center gap-2">
                                    <a
                                        href="{{ route('researcher.protocols.show', $protocol) }}"
                                        class="reo-btn reo-btn-secondary reo-btn-sm w-full sm:w-auto"
                                    >
                                        Open Workspace
                                    </a>
                                </div>
                            </div>

                            {{-- 4-Stage Progress Tracker: 1. Intake -> 2. Ethics Review -> 3. Revisions -> 4. Clearance --}}
                            <div class="pt-3 border-t border-hairline-subtle" aria-label="4-stage protocol progress">
                                <ol class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    @foreach ($stages as $stepNum => $stepLabel)
                                        @php
                                            $isCompleted = $stepNum < $stage || ($stepNum === 4 && $isApproved);
                                            $isCurrent = $stepNum === $stage && ! $isApproved;
                                            $barColor = match (true) {
                                                $isCompleted => 'bg-status-approved',
                                                $isCurrent && ($action['requires_action'] || $isDisapproved) => 'bg-status-action',
                                                $isCurrent => 'bg-crimson',
                                                default => 'bg-surface-subtle',
                                            };
                                            $textColor = match (true) {
                                                $isCompleted => 'text-status-approved',
                                                $isCurrent && ($action['requires_action'] || $isDisapproved) => 'text-status-action',
                                                $isCurrent => 'text-crimson',
                                                default => 'text-ink-muted',
                                            };
                                        @endphp
                                        <li class="space-y-1.5 min-w-0">
                                            <div class="h-1.5 w-full rounded-full {{ $barColor }}"></div>
                                            <div class="flex items-center gap-1.5 text-xs font-semibold leading-tight {{ $textColor }} reo-tabular">
                                                <span>{{ $stepNum }}.</span>
                                                <span>{{ $stepLabel }}</span>
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>

                            {{-- Prominent Next Action Callout (Tonal Surface, Zero Box-in-Box Border) --}}
                            <div class="rounded-lg px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $calloutStyles }}">
                                <div class="min-w-0 space-y-0.5">
                                    <div class="text-[11px] font-bold uppercase tracking-wider {{ $calloutLabelClass }}">
                                        Next Action: {{ $action['label'] }}
                                    </div>
                                    <p class="text-xs sm:text-sm text-ink-secondary leading-relaxed">
                                        {{ $action['summary'] }}
                                    </p>
                                </div>
                                <a
                                    href="{{ $action['cta_url'] }}"
                                    @class([
                                        'reo-btn reo-btn-sm shrink-0 w-full sm:w-auto sm:self-center !whitespace-normal text-center',
                                        'reo-btn-primary' => $action['requires_action'],
                                        'reo-btn-success' => $action['tone'] === 'success',
                                        'reo-btn-secondary' => ! $action['requires_action'] && $action['tone'] !== 'success',
                                    ])
                                >
                                    {{ $action['cta_label'] }}
                                </a>
                            </div>
                        </div>

                        {{-- Compact Metadata Ledger Footer --}}
                        <div class="reo-card-footer flex-wrap text-xs text-ink-muted reo-tabular">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5">
                                <span>Files: <strong class="text-ink">{{ (int) $protocol->active_documents_count }}</strong></span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span>OR:</span>
                                    <x-ui.status-badge :status="$protocol->or_status" />
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <span>CV:</span>
                                    <x-ui.status-badge :status="$protocol->cv_status ?: 'pending'" />
                                </span>
                                @if ((int) $protocol->current_revision_round > 0)
                                    <span>Revision Round: <strong class="text-ink">{{ $protocol->current_revision_round }}</strong></span>
                                @endif
                            </div>

                            @if ($protocol->upcomingAppointment)
                                @php
                                    $isPickupAppt = in_array(strtolower(trim((string) ($protocol->upcomingAppointment->stage ?? ''))), ['certificate pickup', 'certificate_pickup'], true);
                                @endphp
                                <span class="font-semibold {{ $isPickupAppt ? 'text-status-approved' : 'text-status-triage' }}">
                                    {{ $protocol->upcomingAppointment->stage ?: 'Appointment' }}: {{ $protocol->upcomingAppointment->appointment_date?->format('M d, Y') }}
                                </span>
                            @elseif ($protocol->approved_at && $protocol->expires_at)
                                <span class="font-semibold text-status-approved">
                                    Valid Until: {{ $protocol->expires_at->format('M d, Y') }}
                                </span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if ($protocols->hasPages())
                <div class="pt-2">
                    {{ $protocols->links() }}
                </div>
            @endif
        @endif
    </div>
</x-layouts.app>
