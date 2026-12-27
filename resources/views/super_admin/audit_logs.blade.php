@php
    $hasActiveFilters = collect($filters)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
    $byClassification = $revenueSummary['by_classification'] ?? [];
    $recentReceipts = $revenueSummary['recent_verified_receipts'] ?? collect();
@endphp

<x-layouts.app
    title="Governance Audit & Revenue Ledger"
    subtitle="Read-only system KPIs, verified Official Receipt collections, and immutable workflow audit trail."
>
    <div class="space-y-6">
        {{-- High-Level Governance KPI Strip --}}
        <div class="reo-kpi-strip grid-cols-2 gap-px bg-hairline-subtle lg:grid-cols-5">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Protocols</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) ($kpis['total_protocols'] ?? 0)) }}</div>
                <p class="reo-tabular mt-1 text-xs text-ink-muted">{{ number_format((int) ($kpis['active_protocols'] ?? 0)) }} active in pipeline</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Intake &amp; Review</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-assigned">
                    {{ number_format((int) ($kpis['pending_intake'] ?? 0) + (int) ($kpis['under_review'] ?? 0)) }}
                </div>
                <p class="reo-tabular mt-1 text-xs text-ink-muted">
                    {{ (int) ($kpis['pending_intake'] ?? 0) }} intake, {{ (int) ($kpis['under_review'] ?? 0) }} under review
                </p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Chair &amp; Clearance</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-approved">
                    {{ number_format((int) ($kpis['approved_protocols'] ?? 0)) }}
                </div>
                <p class="reo-tabular mt-1 text-xs text-ink-muted">
                    {{ (int) ($kpis['ready_for_chair'] ?? 0) }} chair queue, {{ (int) ($kpis['disapproved_protocols'] ?? 0) }} disapproved
                </p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Portal Accounts</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) ($kpis['active_users'] ?? 0)) }}</div>
                <p class="reo-tabular mt-1 text-xs text-ink-muted">
                    of {{ number_format((int) ($kpis['total_users'] ?? 0)) }} total users
                </p>
            </div>
            <div class="reo-kpi-cell col-span-2 bg-surface-card lg:col-span-1">
                <div class="reo-kpi-label">Audit Events</div>
                <div class="reo-kpi-value mt-1 text-2xl text-crimson">{{ number_format((int) ($kpis['total_audit_events'] ?? 0)) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Immutable system log</p>
            </div>
        </div>

        {{-- Verified OR Revenue Summary (Asymmetric 5/7 Grid) --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
            {{-- Left 5 Cols: Revenue Summary & Classification Breakdown --}}
            <section class="reo-card flex flex-col overflow-hidden lg:col-span-5">
                <div class="reo-card-header">
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-ink">Verified OR Revenue Summary</h2>
                        <p class="text-xs text-ink-muted">
                            @if(($filters['date_from'] ?? null) || ($filters['date_to'] ?? null))
                                Filtered range: {{ $filters['date_from'] ?: 'Start' }} to {{ $filters['date_to'] ?: 'Present' }}
                            @else
                                All-time Official Receipt verification totals
                            @endif
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-px border-b border-hairline-subtle bg-hairline-subtle sm:grid-cols-2">
                    <div class="bg-surface-50 px-4 py-3.5">
                        <div class="reo-kpi-label">Verified Total</div>
                        <div class="reo-tabular mt-1 text-lg font-bold text-status-approved break-words">
                            PHP {{ number_format((float) ($revenueSummary['verified_total'] ?? 0), 2) }}
                        </div>
                        <div class="reo-tabular text-xs text-ink-muted">{{ number_format((int) ($revenueSummary['verified_count'] ?? 0)) }} receipt(s)</div>
                    </div>
                    <div class="bg-surface-50 px-4 py-3.5">
                        <div class="reo-kpi-label">Pending / Rejected</div>
                        <div class="reo-tabular mt-1 text-lg font-bold text-status-triage break-words">
                            PHP {{ number_format((float) ($revenueSummary['pending_total'] ?? 0), 2) }}
                        </div>
                        <div class="reo-tabular text-xs text-ink-muted">
                            {{ number_format((int) ($revenueSummary['pending_count'] ?? 0)) }} pending &middot; {{ number_format((int) ($revenueSummary['rejected_count'] ?? 0)) }} rejected
                        </div>
                    </div>
                </div>

                <div class="flex-1">
                    @if(empty($byClassification))
                        <div class="p-5 text-sm text-ink-muted">No verified Official Receipts recorded in this period.</div>
                    @else
                        <div class="reo-ledger-scroll">
                            <table class="reo-ledger-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="reo-ledger-th">Classification</th>
                                        <th scope="col" class="reo-ledger-th text-right">Receipts</th>
                                        <th scope="col" class="reo-ledger-th text-right">Verified (PHP)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($byClassification as $row)
                                        <tr class="reo-ledger-row transition-colors duration-150">
                                            <td class="reo-ledger-td font-medium text-ink">{{ $row['classification'] }}</td>
                                            <td class="reo-ledger-td text-right text-ink-secondary reo-tabular">{{ number_format((int) $row['count']) }}</td>
                                            <td class="reo-ledger-td text-right font-semibold text-ink reo-tabular">{{ number_format((float) $row['total'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>

            {{-- Right 7 Cols: Recent Verified Receipts --}}
            <section class="reo-card overflow-hidden lg:col-span-7">
                <div class="reo-card-header">
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-ink">Recent Verified Official Receipts</h2>
                        <p class="text-xs text-ink-muted">Latest 10 Cashier OR verifications processed by Secretariat.</p>
                    </div>
                </div>

                @if($recentReceipts->isEmpty())
                    <div class="p-6 text-sm text-ink-muted">No verified receipts available yet.</div>
                @else
                    {{-- Desktop Table (>= md) --}}
                    <div class="reo-ledger-scroll hidden md:block">
                        <table class="reo-ledger-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="reo-ledger-th">OR #</th>
                                    <th scope="col" class="reo-ledger-th">Protocol &amp; Category</th>
                                    <th scope="col" class="reo-ledger-th text-right">Amount</th>
                                    <th scope="col" class="reo-ledger-th">Verified By</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($recentReceipts as $receipt)
                                    <tr class="reo-ledger-row transition-colors duration-150">
                                        <td class="reo-ledger-td whitespace-nowrap">
                                            <span class="reo-code">{{ $receipt->or_number ?: 'N/A' }}</span>
                                        </td>
                                        <td class="reo-ledger-td max-w-xs">
                                            <div class="truncate text-xs font-semibold text-ink" title="{{ $receipt->study_title }}">
                                                {{ $receipt->display_code }}: {{ $receipt->study_title }}
                                            </div>
                                            <div class="truncate text-xs text-ink-muted">
                                                {{ $receipt->category_name_snapshot ?: $receipt->project_type }}
                                            </div>
                                        </td>
                                        <td class="reo-ledger-td whitespace-nowrap text-right font-semibold text-ink reo-tabular">
                                            PHP {{ number_format((float) $receipt->category_fee_snapshot, 2) }}
                                        </td>
                                        <td class="reo-ledger-td whitespace-nowrap text-xs text-ink-secondary">
                                            <div>{{ $receipt->orVerifier?->full_name ?? 'Secretariat' }}</div>
                                            <div class="reo-tabular text-ink-muted">{{ $receipt->or_verified_at?->format('M d, Y') }}</div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Mobile Receipt Cards (< md) --}}
                    <div class="divide-y divide-hairline-subtle md:hidden">
                        @foreach($recentReceipts as $receipt)
                            <div class="reo-ledger-mobile-card space-y-2 transition-colors duration-150">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="reo-code">{{ $receipt->or_number ?: 'N/A' }}</span>
                                    <span class="reo-tabular text-sm font-bold text-ink">
                                        PHP {{ number_format((float) $receipt->category_fee_snapshot, 2) }}
                                    </span>
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold leading-snug text-ink break-words">
                                        {{ $receipt->display_code }}: {{ $receipt->study_title }}
                                    </p>
                                    <p class="mt-0.5 text-xs text-ink-muted break-words">
                                        {{ $receipt->category_name_snapshot ?: $receipt->project_type }}
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted">
                                    <span class="break-words">{{ $receipt->orVerifier?->full_name ?? 'Secretariat' }}</span>
                                    <span class="reo-tabular">{{ $receipt->or_verified_at?->format('M d, Y') }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>

        {{-- Filterable 25-Row Audit Log Ledger --}}
        <section class="reo-ledger-wrap">
            <div class="border-b border-hairline px-4 py-4 sm:px-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-ink">System &amp; Protocol Audit Trail</h2>
                        <p class="text-xs text-ink-muted">Chronological record of governance actions, state transitions, and security events.</p>
                    </div>
                    @if($hasActiveFilters)
                        <a href="{{ route('super_admin.audit_logs.index') }}" class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150">
                            Clear All Filters
                        </a>
                    @endif
                </div>

                {{-- Unified Filter Bar --}}
                <form method="GET" action="{{ route('super_admin.audit_logs.index') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                    <div class="min-w-0">
                        <label for="audit-action" class="reo-label">Action</label>
                        <select id="audit-action" name="action" class="reo-select">
                            <option value="">All Actions</option>
                            @foreach($availableActions as $act)
                                <option value="{{ $act }}" @selected(($filters['action'] ?? '') === $act)>{{ $act }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label for="audit-role" class="reo-label">Actor Role</label>
                        <select id="audit-role" name="role" class="reo-select">
                            <option value="">All Roles</option>
                            @foreach($roles as $r)
                                <option value="{{ $r->value }}" @selected(($filters['role'] ?? '') === $r->value)>{{ $r->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label for="audit-date-from" class="reo-label">From Date</label>
                        <input id="audit-date-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="reo-input reo-tabular">
                    </div>

                    <div class="min-w-0">
                        <label for="audit-date-to" class="reo-label">To Date</label>
                        <input id="audit-date-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="reo-input reo-tabular">
                    </div>

                    <div class="min-w-0">
                        <label for="audit-protocol-code" class="reo-label">Protocol Code</label>
                        <input id="audit-protocol-code" type="text" name="protocol_code" value="{{ $filters['protocol_code'] ?? '' }}" placeholder="WMSU-REO-..." class="reo-input">
                    </div>

                    <div class="min-w-0">
                        <label for="audit-search" class="reo-label">Keyword / Actor</label>
                        <div class="flex items-center gap-2">
                            <input id="audit-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Description or email..." class="reo-input min-w-0 flex-1">
                            <button type="submit" class="reo-btn reo-btn-primary shrink-0 transition-colors duration-150">Apply</button>
                        </div>
                    </div>
                </form>
            </div>

            @if($logs->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No audit events found"
                        description="No system or protocol audit entries matched the selected filters."
                    >
                        @if($hasActiveFilters)
                            <a href="{{ route('super_admin.audit_logs.index') }}" class="reo-btn reo-btn-secondary transition-colors duration-150">Reset Filters</a>
                        @endif
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Desktop 25-Row Ledger with Expandable JSON Metadata --}}
                <div class="reo-ledger-scroll hidden lg:block">
                    <table class="reo-ledger-table">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th">Timestamp</th>
                                <th scope="col" class="reo-ledger-th">Action</th>
                                <th scope="col" class="reo-ledger-th">Actor</th>
                                <th scope="col" class="reo-ledger-th">Protocol / Scope</th>
                                <th scope="col" class="reo-ledger-th">Description</th>
                                <th scope="col" class="reo-ledger-th text-right">Details</th>
                            </tr>
                        </thead>
                        @foreach($logs as $log)
                                @php
                                    $hasMeta = ! empty($log->metadata) || ! empty($log->ip_address);
                                    $actorRoleLabel = $log->actor?->role instanceof \App\Enums\UserRole
                                        ? $log->actor->role->label()
                                        : ucfirst((string) ($log->actor?->role ?? 'System'));
                                @endphp
                                <tbody x-data="{ open: false }" class="border-b border-hairline-subtle last:border-b-0">
                                    <tr class="reo-ledger-row border-b-0 transition-colors duration-150">
                                        <td class="reo-ledger-td whitespace-nowrap text-xs text-ink-secondary reo-tabular">
                                            <div>{{ $log->created_at?->format('M d, Y') }}</div>
                                            <div class="text-ink-muted">{{ $log->created_at?->format('g:i:s A') }}</div>
                                        </td>
                                        <td class="reo-ledger-td whitespace-nowrap">
                                            <span class="reo-code">{{ $log->action }}</span>
                                            @if($log->from_status || $log->to_status)
                                                <div class="mt-1 text-[11px] text-ink-muted">
                                                    {{ $log->from_status ?: 'none' }} &rarr; {{ $log->to_status ?: 'none' }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="reo-ledger-td whitespace-nowrap">
                                            @if($log->actor)
                                                <div class="text-sm font-medium text-ink">{{ $log->actor->full_name }}</div>
                                                <div class="text-xs text-ink-muted">{{ $actorRoleLabel }}</div>
                                            @else
                                                <span class="text-xs font-semibold uppercase tracking-wider text-ink-muted">System</span>
                                            @endif
                                        </td>
                                        <td class="reo-ledger-td whitespace-nowrap">
                                            @if($log->protocol)
                                                <span class="reo-code">{{ $log->protocol->display_code }}</span>
                                            @else
                                                <span class="text-xs text-ink-muted">Governance</span>
                                            @endif
                                        </td>
                                        <td class="reo-ledger-td max-w-md text-sm text-ink-secondary break-words">
                                            {{ $log->description ?: 'Recorded system event.' }}
                                        </td>
                                        <td class="reo-ledger-td whitespace-nowrap text-right">
                                            @if($hasMeta)
                                                <button
                                                    type="button"
                                                    @click="open = !open"
                                                    :aria-expanded="open"
                                                    class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150"
                                                >
                                                    <span x-text="open ? 'Hide JSON' : 'Metadata'"></span>
                                                </button>
                                            @else
                                                <span class="text-xs text-ink-muted">None</span>
                                            @endif
                                        </td>
                                    </tr>
                                    @if($hasMeta)
                                        <tr
                                            x-show="open"
                                            x-cloak
                                            x-transition:enter="transition-opacity ease-out duration-150"
                                            x-transition:enter-start="opacity-0"
                                            x-transition:enter-end="opacity-100"
                                            x-transition:leave="transition-opacity ease-in duration-150"
                                            x-transition:leave-start="opacity-100"
                                            x-transition:leave-end="opacity-0"
                                            class="bg-surface-50"
                                        >
                                            <td colspan="6" class="px-5 py-3.5">
                                                <div
                                                    x-show="open"
                                                    x-transition:enter="transition ease-out duration-150"
                                                    x-transition:enter-start="opacity-0 -translate-y-1"
                                                    x-transition:enter-end="opacity-100 translate-y-0"
                                                    x-transition:leave="transition ease-in duration-150"
                                                    x-transition:leave-start="opacity-100 translate-y-0"
                                                    x-transition:leave-end="opacity-0 -translate-y-1"
                                                    class="min-w-0 max-w-full"
                                                >
                                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted">
                                                        <span class="font-bold uppercase tracking-wider">Event Metadata Payload</span>
                                                        @if($log->ip_address)
                                                            <span class="reo-tabular font-mono">IP: {{ $log->ip_address }}</span>
                                                        @endif
                                                    </div>
                                                    @if(! empty($log->metadata))
                                                        <pre class="max-w-full overflow-x-auto rounded-lg bg-surface-muted/75 p-3.5 font-mono text-xs leading-relaxed text-ink">{{ json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            @endforeach
                    </table>
                </div>

                {{-- Mobile Responsive Audit Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach($logs as $log)
                        @php
                            $hasMeta = ! empty($log->metadata) || ! empty($log->ip_address);
                            $actorRoleLabel = $log->actor?->role instanceof \App\Enums\UserRole
                                ? $log->actor->role->label()
                                : ucfirst((string) ($log->actor?->role ?? 'System'));
                        @endphp
                        <div x-data="{ open: false }" class="reo-ledger-mobile-card min-w-0 space-y-2.5 transition-colors duration-150">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="reo-code max-w-full overflow-x-auto">{{ $log->action }}</span>
                                <span class="reo-tabular text-xs text-ink-muted">{{ $log->created_at?->format('M d, Y g:i A') }}</span>
                            </div>

                            @if($log->from_status || $log->to_status)
                                <div class="text-xs font-medium text-ink-muted break-words">
                                    {{ $log->from_status ?: 'none' }} &rarr; {{ $log->to_status ?: 'none' }}
                                </div>
                            @endif

                            <p class="text-sm leading-snug text-ink break-words">{{ $log->description ?: 'Recorded system event.' }}</p>

                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted">
                                <span class="break-words">
                                    {{ $log->actor ? ($log->actor->full_name . ' (' . $actorRoleLabel . ')') : 'System' }}
                                </span>
                                @if($log->protocol)
                                    <span class="reo-code text-[11px]">{{ $log->protocol->display_code }}</span>
                                @else
                                    <span class="text-ink-muted">Governance</span>
                                @endif
                            </div>

                            @if($hasMeta)
                                <div class="min-w-0 max-w-full pt-1">
                                    <button
                                        type="button"
                                        @click="open = !open"
                                        :aria-expanded="open"
                                        class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                    >
                                        <span x-text="open ? 'Hide Metadata' : 'Inspect Metadata'"></span>
                                    </button>
                                    <div
                                        x-show="open"
                                        x-cloak
                                        x-transition:enter="transition ease-out duration-150"
                                        x-transition:enter-start="opacity-0 -translate-y-1"
                                        x-transition:enter-end="opacity-100 translate-y-0"
                                        x-transition:leave="transition ease-in duration-150"
                                        x-transition:leave-start="opacity-100 translate-y-0"
                                        x-transition:leave-end="opacity-0 -translate-y-1"
                                        class="mt-2.5 min-w-0 max-w-full space-y-1.5 overflow-hidden"
                                    >
                                        @if($log->ip_address)
                                            <div class="reo-tabular font-mono text-xs text-ink-muted break-all">IP: {{ $log->ip_address }}</div>
                                        @endif
                                        @if(! empty($log->metadata))
                                            <pre class="max-w-full overflow-x-auto rounded-lg bg-surface-muted/75 p-3 font-mono text-xs leading-relaxed text-ink">{{ json_encode($log->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if($logs->hasPages())
                    <div class="border-t border-hairline-subtle px-4 py-3">
                        {{ $logs->links() }}
                    </div>
                @endif
            @endif
        </section>
    </div>
</x-layouts.app>
