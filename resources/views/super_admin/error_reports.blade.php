@php
    use App\Enums\UserRole;
    use App\Models\ErrorReport;

    $serializeReport = static function (ErrorReport $report): array {
        $roleEnum = $report->user?->role instanceof UserRole
            ? $report->user->role
            : UserRole::tryFrom((string) ($report->user_role ?? ''));

        $roleLabel = $roleEnum
            ? $roleEnum->label()
            : ($report->user_role === 'guest' || ! $report->user_role ? 'Guest Visitor' : ucfirst((string) $report->user_role));

        $contextJson = ! empty($report->context)
            ? json_encode($report->context, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : '';

        return [
            'id' => $report->id,
            'reference_code' => $report->reference_code,
            'status' => $report->status,
            'status_label' => $report->statusLabel(),
            'status_tone' => $report->statusToneClass(),
            'http_status' => (int) $report->http_status,
            'method' => $report->method ?: 'GET',
            'url' => $report->url,
            'route_name' => $report->route_name,
            'exception_class' => $report->exception_class,
            'error_message' => $report->error_message,
            'stack_trace' => $report->stack_trace,
            'user_notes' => $report->user_notes,
            'user_agent' => $report->user_agent,
            'context_json' => $contextJson ?: '',
            'user_name' => $report->user?->full_name ?: 'Guest Visitor',
            'user_email' => $report->user?->email ?: 'Unauthenticated session',
            'user_role_label' => $roleLabel,
            'created_at' => $report->created_at?->format('M d, Y g:i:s A') ?? 'Unknown',
            'resolved_by_name' => $report->resolver?->full_name,
            'resolved_at' => $report->resolved_at?->format('M d, Y g:i A'),
            'resolution_notes' => $report->resolution_notes ?? '',
            'update_url' => route('super_admin.error_reports.update', $report),
            'delete_url' => route('super_admin.error_reports.destroy', $report),
        ];
    };

    $reportsMap = [];
    foreach ($reports->items() as $item) {
        $reportsMap[(string) $item->id] = $serializeReport($item);
    }
    if ($selectedReport && ! array_key_exists((string) $selectedReport->id, $reportsMap)) {
        $reportsMap[(string) $selectedReport->id] = $serializeReport($selectedReport);
    }

    $hasActiveFilters = ($filters['status'] ?? 'all') !== 'all'
        || ($filters['http_status'] ?? 'all') !== 'all'
        || ($filters['search'] ?? '') !== '';
@endphp

<x-layouts.app
    title="Crash & Error Reports"
    subtitle="Inspect server exception snapshots, user crash notes, and resolution workflow."
>
    <div
        x-data="reoErrorReportsConsole({
            reportsMap: @js($reportsMap),
            initialReportId: @js($selectedReport?->id ? (string) $selectedReport->id : null),
        })"
        @keydown.escape.window="if (drawerOpen) closeInspector()"
        class="space-y-6"
    >
        @if($errors->any())
            <div role="alert" class="reo-callout reo-callout-rose space-y-1">
                <p class="text-sm font-bold text-status-action">Please fix the following issues:</p>
                <ul class="list-disc pl-5 text-sm text-ink-secondary space-y-0.5 break-words">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- KPI Summary Strip --}}
        <div class="reo-kpi-strip grid-cols-2 gap-px bg-hairline-subtle lg:grid-cols-4">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Open Reports</div>
                <div class="reo-kpi-value mt-1 text-2xl {{ (int) ($kpis['open'] ?? 0) > 0 ? 'text-status-action' : 'text-ink' }}">
                    {{ number_format((int) ($kpis['open'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Awaiting Super Admin triage</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Acknowledged</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-triage">
                    {{ number_format((int) ($kpis['acknowledged'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Under active investigation</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Resolved</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-approved">
                    {{ number_format((int) ($kpis['resolved'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Verified and closed</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Logged</div>
                <div class="reo-kpi-value mt-1 text-2xl">
                    {{ number_format((int) ($kpis['total'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">All captured crash submissions</p>
            </div>
        </div>

        {{-- Filter Bar & Status Tabs --}}
        <section class="reo-ledger-wrap">
            <div class="reo-tabs px-4 no-scrollbar" role="tablist" aria-label="Filter reports by status">
                @foreach ([
                    'all' => ['label' => 'All Reports', 'count' => (int) ($kpis['total'] ?? 0)],
                    'open' => ['label' => 'Open', 'count' => (int) ($kpis['open'] ?? 0)],
                    'acknowledged' => ['label' => 'Acknowledged', 'count' => (int) ($kpis['acknowledged'] ?? 0)],
                    'resolved' => ['label' => 'Resolved', 'count' => (int) ($kpis['resolved'] ?? 0)],
                ] as $tabKey => $tabMeta)
                    <a
                        href="{{ route('super_admin.error_reports.index', array_filter([
                            'status' => $tabKey === 'all' ? null : $tabKey,
                            'http_status' => ($filters['http_status'] ?? 'all') === 'all' ? null : $filters['http_status'],
                            'search' => ($filters['search'] ?? '') !== '' ? $filters['search'] : null,
                        ])) }}"
                        role="tab"
                        aria-selected="{{ ($filters['status'] ?? 'all') === $tabKey ? 'true' : 'false' }}"
                        class="reo-tab {{ ($filters['status'] ?? 'all') === $tabKey ? 'reo-tab-active' : '' }}"
                    >
                        <span>{{ $tabMeta['label'] }}</span>
                        <span class="reo-tabular text-xs opacity-80">({{ number_format($tabMeta['count']) }})</span>
                    </a>
                @endforeach
            </div>

            <div class="border-b border-hairline-subtle px-4 py-4 sm:px-5">
                <form method="GET" action="{{ route('super_admin.error_reports.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-end">
                    @if (($filters['status'] ?? 'all') !== 'all')
                        <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    @endif

                    <div class="sm:col-span-3 min-w-0">
                        <label for="err-http-filter" class="reo-label">HTTP Code</label>
                        <select id="err-http-filter" name="http_status" class="reo-select">
                            <option value="all" @selected(($filters['http_status'] ?? 'all') === 'all')>All HTTP Codes</option>
                            <option value="500" @selected(($filters['http_status'] ?? 'all') === '500')>500 Server Error</option>
                            <option value="419" @selected(($filters['http_status'] ?? 'all') === '419')>419 Session Expired</option>
                            <option value="404" @selected(($filters['http_status'] ?? 'all') === '404')>404 Not Found</option>
                            <option value="403" @selected(($filters['http_status'] ?? 'all') === '403')>403 Forbidden</option>
                            <option value="other" @selected(($filters['http_status'] ?? 'all') === 'other')>Other Codes</option>
                        </select>
                    </div>

                    <div class="sm:col-span-6 min-w-0">
                        <label for="err-search-input" class="reo-label">Search Reports</label>
                        <input
                            id="err-search-input"
                            type="search"
                            name="search"
                            value="{{ $filters['search'] ?? '' }}"
                            placeholder="Reference code, URL, exception class, message, or reporter..."
                            class="reo-input"
                        >
                    </div>

                    <div class="sm:col-span-3 flex items-center gap-2">
                        <button type="submit" class="reo-btn reo-btn-primary w-full sm:w-auto flex-1">
                            Apply
                        </button>
                        @if ($hasActiveFilters)
                            <a href="{{ route('super_admin.error_reports.index') }}" class="reo-btn reo-btn-secondary shrink-0">
                                Reset
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            @if ($reports->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No error reports found"
                        description="No crash or error submissions match the active filters."
                    >
                        @if ($hasActiveFilters)
                            <a href="{{ route('super_admin.error_reports.index') }}" class="reo-btn reo-btn-secondary">
                                Clear Filters
                            </a>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Dense Non-Scrollable table-fixed Desktop Ledger (>= lg) --}}
                <div class="hidden lg:block w-full overflow-hidden">
                    <table class="reo-ledger-table table-fixed w-full">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th w-[17%]">Reference</th>
                                <th scope="col" class="reo-ledger-th w-[12%]">Status</th>
                                <th scope="col" class="reo-ledger-th w-[33%]">Error &amp; Endpoint</th>
                                <th scope="col" class="reo-ledger-th w-[16%]">Reporter</th>
                                <th scope="col" class="reo-ledger-th w-[12%]">Reported</th>
                                <th scope="col" class="reo-ledger-th w-[10%] text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reports as $report)
                                @php
                                    $row = $reportsMap[(string) $report->id];
                                    $httpTone = $report->http_status >= 500
                                        ? 'text-status-action'
                                        : ($report->http_status === 419 ? 'text-status-triage' : 'text-ink-secondary');
                                @endphp
                                <tr class="reo-ledger-row">
                                    <td class="reo-ledger-td">
                                        <button
                                            type="button"
                                            @click="openInspector('{{ $report->id }}')"
                                            class="reo-code hover:text-crimson transition-colors duration-150 max-w-full truncate"
                                            title="Inspect {{ $report->reference_code }}"
                                        >
                                            {{ $report->reference_code }}
                                        </button>
                                        <div class="mt-1 flex items-center gap-1.5 text-xs reo-tabular font-mono {{ $httpTone }}">
                                            <span class="font-semibold">HTTP {{ $report->http_status }}</span>
                                            <span class="text-ink-subtle" aria-hidden="true">&middot;</span>
                                            <span class="text-ink-muted">{{ $report->method }}</span>
                                        </div>
                                    </td>

                                    <td class="reo-ledger-td">
                                        <span class="reo-status {{ $row['status_tone'] }}">
                                            {{ $row['status_label'] }}
                                        </span>
                                        @if ($report->stack_trace)
                                            <div class="mt-1 text-[11px] font-medium text-ink-muted truncate">Trace captured</div>
                                        @endif
                                    </td>

                                    <td class="reo-ledger-td min-w-0">
                                        <div class="text-sm font-semibold text-ink truncate" title="{{ $report->error_message }}">
                                            {{ $report->error_message }}
                                        </div>
                                        <div class="mt-0.5 text-xs font-mono text-ink-muted truncate" title="{{ $report->url }}">
                                            {{ $report->route_name ? $report->route_name . ' · ' : '' }}{{ $report->url }}
                                        </div>
                                        @if ($report->user_notes)
                                            <div class="mt-1 text-xs text-ink-secondary truncate" title="{{ $report->user_notes }}">
                                                Note: {{ $report->user_notes }}
                                            </div>
                                        @endif
                                    </td>

                                    <td class="reo-ledger-td min-w-0">
                                        <div class="text-sm font-medium text-ink truncate" title="{{ $row['user_name'] }}">
                                            {{ $row['user_name'] }}
                                        </div>
                                        <div class="text-xs text-ink-muted truncate" title="{{ $row['user_role_label'] }}">
                                            {{ $row['user_role_label'] }}
                                        </div>
                                    </td>

                                    <td class="reo-ledger-td text-xs text-ink-secondary reo-tabular">
                                        <div class="truncate">{{ $report->created_at?->format('M d, Y') }}</div>
                                        <div class="text-ink-muted truncate">{{ $report->created_at?->format('g:i A') }}</div>
                                    </td>

                                    <td class="reo-ledger-td text-right">
                                        <button
                                            type="button"
                                            @click="openInspector('{{ $report->id }}')"
                                            class="reo-btn reo-btn-secondary reo-btn-sm"
                                        >
                                            Inspect
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Responsive Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach ($reports as $report)
                        @php
                            $row = $reportsMap[(string) $report->id];
                        @endphp
                        <div class="reo-ledger-mobile-card min-w-0 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span class="reo-code">{{ $report->reference_code }}</span>
                                    <span class="font-mono text-xs font-semibold reo-tabular {{ $report->http_status >= 500 ? 'text-status-action' : 'text-ink-secondary' }}">
                                        HTTP {{ $report->http_status }} {{ $report->method }}
                                    </span>
                                </div>
                                <span class="reo-status {{ $row['status_tone'] }}">
                                    {{ $row['status_label'] }}
                                </span>
                            </div>

                            <div class="min-w-0 space-y-1">
                                <p class="text-sm font-semibold text-ink leading-snug break-words">
                                    {{ $report->error_message }}
                                </p>
                                <p class="text-xs font-mono text-ink-muted break-all">
                                    {{ $report->url }}
                                </p>
                                @if ($report->user_notes)
                                    <p class="text-xs text-ink-secondary break-words pt-1">
                                        Note: {{ $report->user_notes }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-hairline-subtle text-xs text-ink-muted">
                                <div class="min-w-0">
                                    <span class="font-medium text-ink">{{ $row['user_name'] }}</span>
                                    <span>({{ $row['user_role_label'] }})</span>
                                    <span class="block reo-tabular">{{ $row['created_at'] }}</span>
                                </div>
                                <button
                                    type="button"
                                    @click="openInspector('{{ $report->id }}')"
                                    class="reo-btn reo-btn-secondary reo-btn-sm shrink-0"
                                >
                                    Inspect Report
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($reports->hasPages())
                    <div class="border-t border-hairline-subtle px-4 py-3">
                        {{ $reports->links() }}
                    </div>
                @endif
            @endif
        </section>

        {{-- Slide-Over Debug Inspector Drawer (z-50 isolate) --}}
        <template x-teleport="body">
            <div
                x-show="drawerOpen"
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
                aria-labelledby="inspector-drawer-title"
            >
                <div
                    x-show="drawerOpen"
                    x-transition:enter="transition-opacity ease-out duration-180"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition-opacity ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    @click="closeInspector()"
                    class="reo-scrim"
                    aria-hidden="true"
                ></div>

                <aside
                    x-show="drawerOpen"
                    x-transition:enter="transform transition ease-out duration-200"
                    x-transition:enter-start="translate-x-full"
                    x-transition:enter-end="translate-x-0"
                    x-transition:leave="transform transition ease-in duration-150"
                    x-transition:leave-start="translate-x-0"
                    x-transition:leave-end="translate-x-full"
                    class="reo-drawer reo-drawer-wide w-full max-w-full sm:max-w-2xl"
                >
                    <template x-if="active">
                        <div class="flex flex-col h-full min-h-0">
                            {{-- Drawer Header --}}
                            <div class="px-5 py-4 border-b border-hairline bg-surface-card flex items-start justify-between gap-3 shrink-0">
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="reo-code" x-text="active.reference_code"></span>
                                        <span class="font-mono text-xs font-bold reo-tabular text-crimson" x-text="'HTTP ' + active.http_status + ' · ' + active.method"></span>
                                        <span class="reo-status" :class="active.status_tone" x-text="active.status_label"></span>
                                    </div>
                                    <h2 id="inspector-drawer-title" class="font-heading text-base font-bold text-ink">
                                        Debug Inspector
                                    </h2>
                                    <p class="text-xs text-ink-muted reo-tabular" x-text="'Reported ' + active.created_at"></p>
                                </div>
                                <button
                                    type="button"
                                    @click="closeInspector()"
                                    class="reo-btn-icon shrink-0"
                                    aria-label="Close debug inspector"
                                >
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>

                            {{-- Scrollable Diagnostic Payload --}}
                            <div class="flex-1 overflow-y-auto overscroll-contain p-5 space-y-5 min-w-0">
                                {{-- Reporter & Endpoint Metadata --}}
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div class="reo-panel-muted space-y-1">
                                        <div class="reo-kpi-label">Reporter &amp; Role</div>
                                        <div class="text-sm font-semibold text-ink break-words" x-text="active.user_name"></div>
                                        <div class="text-xs text-ink-secondary break-all" x-text="active.user_email"></div>
                                        <div class="text-xs font-semibold text-crimson" x-text="active.user_role_label"></div>
                                    </div>

                                    <div class="reo-panel-muted space-y-1">
                                        <div class="reo-kpi-label">Route &amp; Request</div>
                                        <div class="text-xs font-mono font-semibold text-ink break-all" x-text="active.route_name || 'Unmatched route'"></div>
                                        <div class="text-xs font-mono text-ink-secondary break-all" x-text="active.url"></div>
                                        <div class="text-[11px] text-ink-muted break-words" x-show="active.user_agent" x-text="active.user_agent"></div>
                                    </div>
                                </div>

                                {{-- User Notes --}}
                                <div class="space-y-1.5">
                                    <h3 class="reo-label mb-0">User Notes</h3>
                                    <template x-if="active.user_notes">
                                        <div class="reo-callout reo-callout-amber text-sm text-ink whitespace-pre-line break-words" x-text="active.user_notes"></div>
                                    </template>
                                    <template x-if="!active.user_notes">
                                        <div class="reo-panel-muted text-xs text-ink-muted">No user notes were submitted with this report.</div>
                                    </template>
                                </div>

                                {{-- Exception Class & Message --}}
                                <div class="space-y-1.5">
                                    <h3 class="reo-label mb-0">Exception &amp; Message</h3>
                                    <div class="reo-callout reo-callout-crimson space-y-1.5">
                                        <div class="font-mono text-xs font-semibold text-crimson break-all" x-text="active.exception_class || 'Client / Generic HTTP Error'"></div>
                                        <p class="text-sm font-medium text-ink whitespace-pre-line break-words" x-text="active.error_message"></p>
                                    </div>
                                </div>

                                {{-- Stack Trace --}}
                                <div class="space-y-1.5 min-w-0">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="reo-label mb-0">Server Stack Trace</h3>
                                        <button
                                            x-show="active.stack_trace"
                                            type="button"
                                            @click="copyTrace()"
                                            class="reo-btn reo-btn-ghost reo-btn-sm"
                                        >
                                            <span x-text="copiedTrace ? 'Copied Trace' : 'Copy Trace'"></span>
                                        </button>
                                    </div>
                                    <template x-if="active.stack_trace">
                                        <pre class="overflow-x-auto max-w-full max-h-72 overflow-y-auto rounded-lg bg-obsidian p-3.5 font-mono text-xs leading-relaxed text-obsidian-muted" x-text="active.stack_trace"></pre>
                                    </template>
                                    <template x-if="!active.stack_trace">
                                        <div class="reo-panel-muted text-xs text-ink-muted">No server stack trace was attached to this report.</div>
                                    </template>
                                </div>

                                {{-- Request Context JSON --}}
                                <div class="space-y-1.5 min-w-0">
                                    <h3 class="reo-label mb-0">Sanitized Request Context JSON</h3>
                                    <template x-if="active.context_json">
                                        <pre class="overflow-x-auto max-w-full max-h-60 overflow-y-auto rounded-lg bg-surface-muted p-3.5 font-mono text-xs leading-relaxed text-ink" x-text="active.context_json"></pre>
                                    </template>
                                    <template x-if="!active.context_json">
                                        <div class="reo-panel-muted text-xs text-ink-muted">No request context metadata recorded.</div>
                                    </template>
                                </div>

                                {{-- Triage & Resolution Form --}}
                                <div class="pt-4 border-t border-hairline-subtle space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h3 class="font-heading text-sm font-bold text-ink">Update Status &amp; Resolution Notes</h3>
                                        <span
                                            x-show="active.resolved_at"
                                            class="text-xs text-status-approved reo-tabular"
                                            x-text="'Resolved by ' + (active.resolved_by_name || 'Super Admin') + ' on ' + active.resolved_at"
                                        ></span>
                                    </div>

                                    <form method="POST" :action="active.update_url" class="space-y-3.5">
                                        @csrf
                                        <input type="hidden" name="_method" value="PATCH">

                                        <div>
                                            <label for="inspector-status" class="reo-label">Report Status</label>
                                            <select id="inspector-status" name="status" x-model="formStatus" required class="reo-select">
                                                <option value="open">Open</option>
                                                <option value="acknowledged">Acknowledged</option>
                                                <option value="resolved">Resolved</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label for="inspector-resolution-notes" class="reo-label">Resolution Notes</label>
                                            <textarea
                                                id="inspector-resolution-notes"
                                                name="resolution_notes"
                                                x-model="formResolutionNotes"
                                                rows="3"
                                                maxlength="4000"
                                                placeholder="Document root cause, fix commit, or follow-up action..."
                                                class="reo-textarea"
                                            ></textarea>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2.5 pt-2">
                                            <button
                                                type="button"
                                                @click="confirmDelete()"
                                                class="reo-btn reo-btn-ghost reo-btn-sm text-status-action"
                                            >
                                                Delete Report
                                            </button>

                                            <div class="flex items-center gap-2">
                                                <button type="button" @click="closeInspector()" class="reo-btn reo-btn-secondary">
                                                    Close
                                                </button>
                                                <button type="submit" class="reo-btn reo-btn-primary">
                                                    Save Resolution
                                                </button>
                                            </div>
                                        </div>
                                    </form>

                                    <form x-ref="deleteForm" method="POST" :action="active.delete_url" class="hidden">
                                        @csrf
                                        <input type="hidden" name="_method" value="DELETE">
                                    </form>
                                </div>
                            </div>
                        </div>
                    </template>
                </aside>
            </div>
        </template>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoErrorReportsConsole', (cfg) => ({
                reportsMap: cfg.reportsMap || {},
                drawerOpen: false,
                active: null,
                formStatus: 'open',
                formResolutionNotes: '',
                copiedTrace: false,

                init() {
                    if (cfg.initialReportId && this.reportsMap[String(cfg.initialReportId)]) {
                        this.openInspector(cfg.initialReportId);
                    }
                },

                openInspector(id) {
                    const item = this.reportsMap[String(id)];
                    if (!item) return;
                    this.active = item;
                    this.formStatus = item.status || 'open';
                    this.formResolutionNotes = item.resolution_notes || '';
                    this.copiedTrace = false;
                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                closeInspector() {
                    this.drawerOpen = false;
                    document.documentElement.classList.remove('overflow-hidden');
                },

                copyTrace() {
                    if (!this.active || !this.active.stack_trace || !navigator.clipboard) return;
                    navigator.clipboard.writeText(this.active.stack_trace).then(() => {
                        this.copiedTrace = true;
                        setTimeout(() => { this.copiedTrace = false; }, 2000);
                    }).catch(() => {});
                },

                async confirmDelete() {
                    if (!this.active) return;
                    const ok = await window.reoConfirm({
                        title: 'Delete Error Report',
                        message: `Permanently remove crash report ${this.active.reference_code}? This action is logged in the governance audit trail.`,
                        confirmText: 'Delete Report',
                        cancelText: 'Cancel',
                        variant: 'danger',
                    });
                    if (ok && this.$refs.deleteForm) {
                        this.$refs.deleteForm.submit();
                    }
                },
            }));
        });
    </script>
</x-layouts.app>
