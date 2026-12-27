@php
    $exportParams = array_filter($filters, fn ($v) => $v !== null && $v !== '');

    $totalProtocols = (int) ($kpis['total'] ?? 0);
    $activeProtocols = (int) ($kpis['active'] ?? 0);
    $underReviewProtocols = (int) ($kpis['under_review'] ?? 0);
    $readyForChairProtocols = (int) ($kpis['ready_for_chair'] ?? 0);
    $approvedProtocols = (int) ($kpis['approved'] ?? 0);
    $avgTurnaroundDays = (float) ($kpis['avg_turnaround_days'] ?? 0.0);

    $sharePct = static fn (int $part, int $whole): string => $whole > 0
        ? number_format(($part / $whole) * 100, 1) . '%'
        : '0.0%';
@endphp

<x-layouts.app title="Institutional Ethics Analytics" subtitle="Protocol throughput, review pathway distribution, turnaround performance, and verified OR revenue">
    <x-slot:actions>
        <a
            href="{{ route('secretariat.analytics.csv', $exportParams) }}"
            class="hidden sm:inline-flex reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150"
            aria-label="Export CSV"
            title="Export CSV"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
            </svg>
            <span>Export CSV</span>
        </a>
        <a
            href="{{ route('secretariat.analytics.docx', $exportParams) }}"
            class="hidden sm:inline-flex reo-btn reo-btn-primary reo-btn-sm min-h-[44px] transition-colors duration-150"
            aria-label="Export Word (.docx)"
            title="Export Word (.docx)"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
            </svg>
            <span class="hidden md:inline">Export Word (.docx)</span>
            <span class="md:hidden">Word (.docx)</span>
        </a>
    </x-slot:actions>

    <script>
        window.reoSecretariatAnalytics = function (chartData) {
            return {
                charts: [],

                init() {
                    this.$nextTick(() => this.renderCharts());
                },

                destroy() {
                    this.charts.forEach((c) => c?.destroy());
                    this.charts = [];
                },

                renderCharts() {
                    if (!window.Chart || !window.reoChartPalette) return;
                    const Chart = window.Chart;
                    const palette = window.reoChartPalette;

                    // 1. Monthly Submissions vs Approvals Trend
                    if (this.$refs.monthlyCanvas) {
                        this.charts.push(new Chart(this.$refs.monthlyCanvas, {
                            type: 'line',
                            data: {
                                labels: chartData.monthly?.labels || [],
                                datasets: [
                                    {
                                        label: 'Submissions',
                                        data: chartData.monthly?.submissions || [],
                                        borderColor: palette.crimson,
                                        backgroundColor: palette.crimsonSoft,
                                        fill: true,
                                        tension: 0.28,
                                        borderWidth: 2.25,
                                        pointRadius: 3.5,
                                        pointHoverRadius: 5,
                                    },
                                    {
                                        label: 'Approvals',
                                        data: chartData.monthly?.approvals || [],
                                        borderColor: palette.emerald,
                                        backgroundColor: 'transparent',
                                        fill: false,
                                        tension: 0.28,
                                        borderWidth: 2.25,
                                        pointRadius: 3.5,
                                        pointHoverRadius: 5,
                                    },
                                ],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                layout: {
                                    padding: { top: 4, right: 8, bottom: 4, left: 4 },
                                },
                                plugins: {
                                    legend: {
                                        position: 'top',
                                        align: 'end',
                                        labels: {
                                            usePointStyle: true,
                                            boxWidth: 8,
                                            padding: 16,
                                        },
                                    },
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        ticks: { precision: 0, padding: 8 },
                                        grid: { color: palette.hairline },
                                    },
                                    x: {
                                        ticks: { padding: 8 },
                                        grid: { display: false },
                                    },
                                },
                            },
                        }));
                    }

                    // 2. Review Type Breakdown Doughnut
                    if (this.$refs.reviewTypeCanvas) {
                        this.charts.push(new Chart(this.$refs.reviewTypeCanvas, {
                            type: 'doughnut',
                            data: {
                                labels: chartData.reviewType?.labels || [],
                                datasets: [{
                                    data: chartData.reviewType?.data || [],
                                    backgroundColor: [palette.muted, palette.emerald, palette.blue, palette.crimson],
                                    borderColor: '#ffffff',
                                    borderWidth: 2,
                                    hoverOffset: 6,
                                }],
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                cutout: '62%',
                                layout: {
                                    padding: { top: 6, right: 8, bottom: 6, left: 8 },
                                },
                                plugins: {
                                    legend: {
                                        position: 'bottom',
                                        labels: {
                                            usePointStyle: true,
                                            boxWidth: 8,
                                            padding: 16,
                                        },
                                    },
                                },
                            },
                        }));
                    }

                    // 3. Canonical Status Distribution Horizontal Bar
                    if (this.$refs.statusCanvas) {
                        const statusLabels = [];
                        const statusValues = [];
                        const rawLabels = chartData.status?.labels || [];
                        const rawData = chartData.status?.data || [];
                        rawLabels.forEach((lbl, idx) => {
                            if (Number(rawData[idx] || 0) > 0) {
                                statusLabels.push(lbl);
                                statusValues.push(Number(rawData[idx]));
                            }
                        });
                        this.charts.push(new Chart(this.$refs.statusCanvas, {
                            type: 'bar',
                            data: {
                                labels: statusLabels.length > 0 ? statusLabels : rawLabels.slice(0, 6),
                                datasets: [{
                                    label: 'Protocols',
                                    data: statusValues.length > 0 ? statusValues : rawData.slice(0, 6),
                                    backgroundColor: palette.crimson,
                                    borderRadius: 6,
                                    maxBarThickness: 26,
                                }],
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                layout: {
                                    padding: { top: 4, right: 12, bottom: 4, left: 4 },
                                },
                                plugins: { legend: { display: false } },
                                scales: {
                                    x: {
                                        beginAtZero: true,
                                        ticks: { precision: 0, padding: 8 },
                                        grid: { color: palette.hairline },
                                    },
                                    y: {
                                        ticks: { padding: 8 },
                                        grid: { display: false },
                                    },
                                },
                            },
                        }));
                    }

                    // 4. College / Institutional Distribution
                    if (this.$refs.collegeCanvas) {
                        this.charts.push(new Chart(this.$refs.collegeCanvas, {
                            type: 'bar',
                            data: {
                                labels: chartData.colleges?.labels || [],
                                datasets: [{
                                    label: 'Protocols',
                                    data: chartData.colleges?.data || [],
                                    backgroundColor: palette.blue,
                                    borderRadius: 6,
                                    maxBarThickness: 28,
                                }],
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true,
                                maintainAspectRatio: false,
                                layout: {
                                    padding: { top: 4, right: 12, bottom: 4, left: 4 },
                                },
                                plugins: { legend: { display: false } },
                                scales: {
                                    x: {
                                        beginAtZero: true,
                                        ticks: { precision: 0, padding: 8 },
                                        grid: { color: palette.hairline },
                                    },
                                    y: {
                                        ticks: { padding: 8 },
                                        grid: { display: false },
                                    },
                                },
                            },
                        }));
                    }
                },
            };
        };
    </script>

    <div x-data="reoSecretariatAnalytics(@js($chartData))" class="space-y-6 lg:space-y-8">
        {{-- Mobile Export Bar (keeps topbar H1 uncrushed on 360px-430px screens) --}}
        <div class="flex sm:hidden items-center gap-2.5">
            <a
                href="{{ route('secretariat.analytics.csv', $exportParams) }}"
                class="reo-btn reo-btn-secondary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150"
            >
                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span>Export CSV</span>
            </a>
            <a
                href="{{ route('secretariat.analytics.docx', $exportParams) }}"
                class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150"
            >
                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                </svg>
                <span>Export Word</span>
            </a>
        </div>

        {{-- Unified Page-Level Filter Bar --}}
        <section class="reo-card p-5 sm:p-6">
            <form method="GET" action="{{ route('secretariat.analytics') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
                <div class="min-w-0">
                    <label for="an-date-from" class="reo-label">Date From</label>
                    <input id="an-date-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="reo-input reo-tabular">
                </div>
                <div class="min-w-0">
                    <label for="an-date-to" class="reo-label">Date To</label>
                    <input id="an-date-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="reo-input reo-tabular">
                </div>
                <div class="min-w-0">
                    <label for="an-review-type" class="reo-label">Review Type</label>
                    <select id="an-review-type" name="review_type" class="reo-select">
                        <option value="">All Pathways</option>
                        @foreach ($reviewTypes as $rt)
                            <option value="{{ $rt->value }}" @selected($filters['review_type'] === $rt->value)>{{ $rt->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="an-status" class="reo-label">Status</label>
                    <select id="an-status" name="status" class="reo-select">
                        <option value="">All Statuses</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="min-w-0">
                    <label for="an-college" class="reo-label">College</label>
                    <select id="an-college" name="college_id" class="reo-select">
                        <option value="">All Colleges</option>
                        @foreach ($colleges as $col)
                            <option value="{{ $col->id }}" @selected((int) $filters['college_id'] === $col->id)>{{ $col->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2.5 min-w-0">
                    <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150">Apply</button>
                    @if (! empty($exportParams))
                        <a href="{{ route('secretariat.analytics') }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">Reset</a>
                    @endif
                </div>
            </form>
        </section>

        {{-- Executive Operational KPI Grid (3-Column Airy Layout on Desktop) --}}
        <section aria-label="Operational key performance indicators" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
            <article class="reo-card p-5 sm:p-6 flex flex-col justify-between gap-2.5">
                <p class="reo-kpi-label leading-tight">Total Protocols</p>
                <p class="text-2xl sm:text-3xl font-heading font-semibold tracking-tight text-ink reo-tabular">
                    {{ number_format($totalProtocols) }}
                </p>
                <p class="text-xs text-ink-muted leading-relaxed">
                    {{ empty($exportParams) ? 'All recorded ethics submissions in scope' : 'Records matching active filter criteria' }}
                </p>
            </article>

            <article class="reo-card p-5 sm:p-6 flex flex-col justify-between gap-2.5">
                <p class="reo-kpi-label leading-tight">Active Pipeline</p>
                <p class="text-2xl sm:text-3xl font-heading font-semibold tracking-tight text-status-assigned reo-tabular">
                    {{ number_format($activeProtocols) }}
                </p>
                <p class="text-xs text-ink-muted leading-relaxed reo-tabular">
                    {{ $sharePct($activeProtocols, $totalProtocols) }} of total submissions currently in progress
                </p>
            </article>

            <article class="reo-card p-5 sm:p-6 flex flex-col justify-between gap-2.5">
                <p class="reo-kpi-label leading-tight">Under Review</p>
                <p class="text-2xl sm:text-3xl font-heading font-semibold tracking-tight text-status-review reo-tabular">
                    {{ number_format($underReviewProtocols) }}
                </p>
                <p class="text-xs text-ink-muted leading-relaxed reo-tabular">
                    {{ $sharePct($underReviewProtocols, $totalProtocols) }} undergoing active reviewer evaluation
                </p>
            </article>

            <article class="reo-card p-5 sm:p-6 flex flex-col justify-between gap-2.5">
                <p class="reo-kpi-label leading-tight">Ready for Chair</p>
                <p class="text-2xl sm:text-3xl font-heading font-semibold tracking-tight text-status-triage reo-tabular">
                    {{ number_format($readyForChairProtocols) }}
                </p>
                <p class="text-xs text-ink-muted leading-relaxed reo-tabular">
                    {{ $sharePct($readyForChairProtocols, $totalProtocols) }} queued for final Chair decision
                </p>
            </article>

            <article class="reo-card p-5 sm:p-6 flex flex-col justify-between gap-2.5">
                <p class="reo-kpi-label leading-tight">Approved</p>
                <p class="text-2xl sm:text-3xl font-heading font-semibold tracking-tight text-status-approved reo-tabular">
                    {{ number_format($approvedProtocols) }}
                </p>
                <p class="text-xs text-ink-muted leading-relaxed reo-tabular">
                    {{ $sharePct($approvedProtocols, $totalProtocols) }} approval rate across selected scope
                </p>
            </article>

            <article class="reo-card p-5 sm:p-6 flex flex-col justify-between gap-2.5">
                <p class="reo-kpi-label leading-tight">Avg Turnaround</p>
                <p class="text-2xl sm:text-3xl font-heading font-semibold tracking-tight text-ink reo-tabular">
                    {{ number_format($avgTurnaroundDays, 1) }}
                    <span class="text-sm sm:text-base font-medium text-ink-muted">days</span>
                </p>
                <p class="text-xs text-ink-muted leading-relaxed">
                    Mean calendar days from submission to approval
                </p>
            </article>
        </section>

        {{-- Verified OR Revenue Summary Band --}}
        <section class="reo-card overflow-hidden">
            <div class="px-5 py-4 sm:px-6 border-b border-hairline-subtle bg-surface-50 flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="font-heading text-sm sm:text-base font-bold text-ink">Official Receipt Revenue Overview</h2>
                    <p class="text-xs text-ink-muted mt-0.5">Verified collections, pending OR checks, and remaining unsubmitted protocol fee balances.</p>
                </div>
                <span class="text-xs font-semibold text-status-approved reo-tabular">
                    {{ number_format($feeSummary['verified_or_count']) }} Verified OR{{ (int) $feeSummary['verified_or_count'] === 1 ? '' : 's' }}
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-hairline-subtle">
                <div class="p-5 sm:p-6 space-y-1.5 min-w-0">
                    <p class="reo-kpi-label leading-tight">Verified OR Revenue</p>
                    <p class="text-2xl font-heading font-semibold tracking-tight text-status-approved reo-tabular break-words">
                        PHP {{ number_format((float) $feeSummary['verified_revenue'], 2) }}
                    </p>
                    <p class="text-xs text-ink-muted reo-tabular">
                        {{ number_format($feeSummary['verified_or_count']) }} verified official receipts recorded
                    </p>
                </div>

                <div class="p-5 sm:p-6 space-y-1.5 min-w-0">
                    <p class="reo-kpi-label leading-tight">Pending OR Verification</p>
                    <p class="text-2xl font-heading font-semibold tracking-tight text-status-triage reo-tabular break-words">
                        PHP {{ number_format((float) $feeSummary['pending_revenue'], 2) }}
                    </p>
                    <p class="text-xs text-ink-muted reo-tabular">
                        {{ number_format($feeSummary['rejected_or_count']) }} rejected ORs awaiting re-upload
                    </p>
                </div>

                <div class="p-5 sm:p-6 space-y-1.5 min-w-0">
                    <p class="reo-kpi-label leading-tight">Unsubmitted Fee Balance</p>
                    <p class="text-2xl font-heading font-semibold tracking-tight text-ink-secondary reo-tabular break-words">
                        PHP {{ number_format((float) $feeSummary['unsubmitted_revenue'], 2) }}
                    </p>
                    <p class="text-xs text-ink-muted">
                        Protocols without uploaded OR proof
                    </p>
                </div>
            </div>
        </section>

        {{-- Spacious 2-Column Chart.js Analytics Grid --}}
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
            <section class="reo-card p-5 sm:p-6 flex flex-col gap-5 min-w-0">
                <div class="min-w-0">
                    <h3 class="font-heading text-base font-bold text-ink">Monthly Submissions vs. Approvals</h3>
                    <p class="text-xs sm:text-sm text-ink-muted mt-1">Time-series intake and approval volume within the selected date window.</p>
                </div>
                <div class="relative h-72 sm:h-80 w-full min-w-0 overflow-hidden">
                    <canvas x-ref="monthlyCanvas" aria-label="Monthly submissions and approvals chart"></canvas>
                </div>
            </section>

            <section class="reo-card p-5 sm:p-6 flex flex-col gap-5 min-w-0">
                <div class="min-w-0">
                    <h3 class="font-heading text-base font-bold text-ink">Review Type Breakdown</h3>
                    <p class="text-xs sm:text-sm text-ink-muted mt-1">Protocol share across Exempt, Expedited, Full Board, and Unassigned pathways.</p>
                </div>
                <div class="relative h-72 sm:h-80 w-full min-w-0 overflow-hidden">
                    <canvas x-ref="reviewTypeCanvas" aria-label="Review type distribution chart"></canvas>
                </div>
            </section>

            <section class="reo-card p-5 sm:p-6 flex flex-col gap-5 min-w-0">
                <div class="min-w-0">
                    <h3 class="font-heading text-base font-bold text-ink">Protocol Status Distribution</h3>
                    <p class="text-xs sm:text-sm text-ink-muted mt-1">Current protocol volume across canonical workflow stages.</p>
                </div>
                <div class="relative h-72 sm:h-80 w-full min-w-0 overflow-hidden">
                    <canvas x-ref="statusCanvas" aria-label="Status distribution chart"></canvas>
                </div>
            </section>

            <section class="reo-card p-5 sm:p-6 flex flex-col gap-5 min-w-0">
                <div class="min-w-0">
                    <h3 class="font-heading text-base font-bold text-ink">Submissions by College / Affiliation</h3>
                    <p class="text-xs sm:text-sm text-ink-muted mt-1">Top 10 contributing academic units and external affiliations.</p>
                </div>
                <div class="relative h-72 sm:h-80 w-full min-w-0 overflow-hidden">
                    <canvas x-ref="collegeCanvas" aria-label="College distribution chart"></canvas>
                </div>
            </section>
        </div>

        {{-- Filtered Protocol Audit Registry (5-Column Non-Scrollable table-fixed Layout) --}}
        <section class="reo-ledger-wrap">
            <div class="px-5 py-4 sm:px-6 border-b border-hairline-subtle bg-surface-50 flex flex-wrap items-center justify-between gap-2">
                <div class="min-w-0">
                    <h3 class="font-heading text-base font-bold text-ink">Filtered Protocol Registry</h3>
                    <p class="text-xs text-ink-muted reo-tabular mt-0.5">
                        Showing {{ $protocols->firstItem() ?? 0 }} to {{ $protocols->lastItem() ?? 0 }} of {{ number_format($protocols->total()) }} matching records
                    </p>
                </div>
            </div>

            @if ($protocols->isEmpty())
                <div class="p-8 sm:p-10">
                    <x-ui.empty-state
                        title="No protocols match the current analytics filters"
                        description="Widen your date range or clear college, status, and review type filters."
                    />
                </div>
            @else
                <div class="hidden lg:block w-full overflow-hidden">
                    <table class="reo-ledger-table table-fixed w-full">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th !pl-5 !pr-3 xl:!px-5 !py-3.5 w-[18%]">Code &amp; Pathway</th>
                                <th scope="col" class="reo-ledger-th !px-3.5 xl:!px-5 !py-3.5 w-[30%]">Protocol &amp; Investigator</th>
                                <th scope="col" class="reo-ledger-th !px-3.5 xl:!px-5 !py-3.5 w-[16%]">Status</th>
                                <th scope="col" class="reo-ledger-th !px-3.5 xl:!px-5 !py-3.5 w-[17%]">Fee &amp; OR</th>
                                <th scope="col" class="reo-ledger-th !pl-3 !pr-5 xl:!px-5 !py-3.5 w-[19%]">Timeline</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($protocols as $protocol)
                                <tr class="reo-ledger-row transition-colors duration-150">
                                    <td class="reo-ledger-td !pl-5 !pr-3 xl:!px-5 !py-3.5 min-w-0">
                                        <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="reo-code hover:text-crimson transition-colors duration-150 max-w-full truncate" title="{{ $protocol->display_code }}">
                                            {{ $protocol->display_code }}
                                        </a>
                                        <span class="block mt-1 text-xs font-medium text-ink-muted truncate" title="{{ $protocol->review_type->label() }}">
                                            {{ $protocol->review_type->label() }}
                                        </span>
                                    </td>

                                    <td class="reo-ledger-td !px-3.5 xl:!px-5 !py-3.5 min-w-0">
                                        <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="font-semibold text-ink hover:text-crimson transition-colors duration-150 block truncate" title="{{ $protocol->study_title }}">
                                            {{ $protocol->study_title }}
                                        </a>
                                        <p class="text-xs text-ink-muted truncate mt-1" title="{{ ($protocol->researcher?->user?->full_name ?? 'Unknown') . ' · ' . ($protocol->researcher?->resolved_college_name ?: 'External') }}">
                                            {{ $protocol->researcher?->user?->full_name ?? 'Unknown' }}
                                            &middot; {{ $protocol->researcher?->resolved_college_name ?: 'External' }}
                                        </p>
                                    </td>

                                    <td class="reo-ledger-td !px-3.5 xl:!px-5 !py-3.5 min-w-0">
                                        <x-ui.status-badge :status="$protocol->status" class="!whitespace-normal leading-snug" />
                                    </td>

                                    <td class="reo-ledger-td !px-3.5 xl:!px-5 !py-3.5 text-xs reo-tabular min-w-0">
                                        <span class="font-semibold text-ink block whitespace-nowrap">
                                            PHP {{ number_format((float) $protocol->category_fee_snapshot, 2) }}
                                        </span>
                                        <span class="block text-ink-muted mt-0.5 truncate" title="{{ $protocol->or_status->label() }}">
                                            {{ $protocol->or_status->label() }}
                                        </span>
                                    </td>

                                    <td class="reo-ledger-td !pl-3 !pr-5 xl:!px-5 !py-3.5 text-xs reo-tabular min-w-0">
                                        <div class="text-ink-secondary whitespace-nowrap">
                                            <span class="text-ink-muted">Sub:</span> {{ $protocol->created_at?->format('M d, Y') ?? 'N/A' }}
                                        </div>
                                        <div class="text-ink-muted mt-0.5 whitespace-nowrap">
                                            <span>App:</span> {{ $protocol->approved_at?->format('M d, Y') ?? 'Pending' }}
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Cards (< lg) --}}
                <div class="lg:hidden divide-y divide-hairline-subtle">
                    @foreach ($protocols as $protocol)
                        <div class="reo-ledger-mobile-card !p-5 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
                                <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="reo-code hover:text-crimson transition-colors duration-150">
                                    {{ $protocol->display_code }}
                                </a>
                                <x-ui.status-badge :status="$protocol->status" />
                            </div>
                            <div class="min-w-0 space-y-1">
                                <a href="{{ route('secretariat.protocols.show', $protocol) }}" class="block font-semibold text-ink text-sm leading-snug break-words hover:text-crimson transition-colors duration-150">
                                    {{ $protocol->study_title }}
                                </a>
                                <p class="text-xs text-ink-muted break-words">
                                    {{ $protocol->researcher?->user?->full_name ?? 'Unknown' }}
                                    &middot; {{ $protocol->researcher?->resolved_college_name ?: 'External' }}
                                    &middot; {{ $protocol->review_type->label() }}
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 text-xs text-ink-muted reo-tabular pt-2 border-t border-hairline-subtle">
                                <span class="font-medium text-ink-secondary">
                                    PHP {{ number_format((float) $protocol->category_fee_snapshot, 2) }} ({{ $protocol->or_status->label() }})
                                </span>
                                <span>
                                    Sub: {{ $protocol->created_at?->format('M d, Y') ?? 'N/A' }}
                                    &middot; App: {{ $protocol->approved_at?->format('M d, Y') ?? 'Pending' }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($protocols->hasPages())
                    <div class="px-5 py-3.5 border-t border-hairline-subtle bg-surface-50">
                        {{ $protocols->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>
