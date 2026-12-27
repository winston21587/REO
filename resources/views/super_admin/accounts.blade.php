@php
    $roleTabs = [
        'all' => ['label' => 'All Accounts', 'count' => (int) ($roleCounts['all'] ?? 0)],
        'admin' => ['label' => 'Secretariat', 'count' => (int) ($roleCounts['admin'] ?? 0)],
        'chair' => ['label' => 'Committee Chair', 'count' => (int) ($roleCounts['chair'] ?? 0)],
        'reviewer' => ['label' => 'Reviewers', 'count' => (int) ($roleCounts['reviewer'] ?? 0)],
        'researcher' => ['label' => 'Researchers', 'count' => (int) ($roleCounts['researcher'] ?? 0)],
        'super_admin' => ['label' => 'Super Admin', 'count' => (int) ($roleCounts['super_admin'] ?? 0)],
    ];

    $roleTone = static function (string $roleValue): string {
        return match ($roleValue) {
            'super_admin' => 'reo-status-action',
            'chair' => 'reo-status-review',
            'admin' => 'reo-status-assigned',
            'reviewer' => 'reo-status-triage',
            default => 'reo-status-neutral',
        };
    };

    $currentUserId = (int) auth()->id();

    $accountsPageConfig = [
        'currentUserId' => $currentUserId,
        'updateUrlTemplate' => route('super_admin.accounts.update', ['user' => '__ID__']),
        'openCreateOnLoad' => $errors->any() && old('_drawer_mode') === 'create',
    ];
@endphp

<x-layouts.app
    title="Account Governance"
    subtitle="Provision committee staff and ethics reviewers, manage access roles, and enforce password security."
>
    <x-slot:actions>
        <button
            type="button"
            onclick="window.dispatchEvent(new CustomEvent('reo:open-provision-account'))"
            class="reo-btn reo-btn-primary min-h-[44px] px-2.5 transition-colors duration-150 sm:px-4"
            aria-label="Provision Account"
            title="Provision Account"
        >
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span class="hidden sm:inline">Provision Account</span>
        </button>
    </x-slot:actions>

    <div
        x-data="reoAccountsGovernance(@js($accountsPageConfig))"
        @reo:open-provision-account.window="openCreateDrawer()"
        class="space-y-6"
    >
        @if($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50/80 p-4">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-status-action" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-status-action">Account update could not be saved:</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-ink-secondary break-words">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        {{-- KPI Summary Strip --}}
        <div class="reo-kpi-strip grid-cols-2 gap-px bg-hairline-subtle lg:grid-cols-4">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Accounts</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) ($roleCounts['all'] ?? 0)) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Across all 5 governance roles</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Active Access</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-approved">{{ number_format((int) ($roleCounts['active'] ?? 0)) }}</div>
                <p class="mt-1 text-xs text-ink-muted">{{ number_format((int) ($roleCounts['inactive'] ?? 0)) }} deactivated</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Committee &amp; Reviewers</div>
                <div class="reo-kpi-value mt-1 text-2xl">
                    {{ number_format((int) ($roleCounts['admin'] ?? 0) + (int) ($roleCounts['chair'] ?? 0) + (int) ($roleCounts['reviewer'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">
                    {{ (int) ($roleCounts['admin'] ?? 0) }} Secretariat, {{ (int) ($roleCounts['chair'] ?? 0) }} Chair, {{ (int) ($roleCounts['reviewer'] ?? 0) }} Reviewers
                </p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">SOP 4.3 Blind Review</div>
                <div class="mt-1.5">
                    @if($globalBlindReviewEnabled)
                        <span class="reo-status reo-status-approved whitespace-normal leading-snug">Enforced Globally</span>
                    @else
                        <span class="reo-status reo-status-triage whitespace-normal leading-snug">Selective Override Active</span>
                    @endif
                </div>
                <p class="mt-1 text-xs text-ink-muted">
                    {{ $globalBlindReviewEnabled ? 'All reviewers mask investigator PII' : 'One or more reviewers can view investigator PII' }}
                </p>
            </div>
        </div>

        {{-- Unified Ledger Wrapper --}}
        <div class="reo-ledger-wrap">
            {{-- Role Tabs + Status & Search Controls --}}
            <div class="space-y-3 border-b border-hairline px-4 pt-3 pb-3">
                <nav class="reo-tabs border-b-0" aria-label="Account role filters">
                    @foreach($roleTabs as $key => $tab)
                        @php $isActive = $roleFilter === $key; @endphp
                        <a
                            href="{{ route('super_admin.accounts.index', array_filter([
                                'role' => $key !== 'all' ? $key : null,
                                'status' => $statusFilter !== 'all' ? $statusFilter : null,
                                'search' => $search !== '' ? $search : null,
                            ])) }}"
                            class="reo-tab transition-colors duration-150 {{ $isActive ? 'reo-tab-active' : '' }}"
                            @if($isActive) aria-current="page" @endif
                        >
                            <span>{{ $tab['label'] }}</span>
                            <span class="reo-tabular rounded bg-surface-muted px-1.5 py-0.5 text-xs font-bold {{ $isActive ? 'text-crimson' : 'text-ink-muted' }}">
                                {{ $tab['count'] }}
                            </span>
                        </a>
                    @endforeach
                </nav>

                <form method="GET" action="{{ route('super_admin.accounts.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    @if($roleFilter !== 'all')
                        <input type="hidden" name="role" value="{{ $roleFilter }}">
                    @endif

                    <div class="sm:w-44">
                        <label for="accounts-status-filter" class="sr-only">Filter by account status</label>
                        <select id="accounts-status-filter" name="status" class="reo-select" onchange="this.form.submit()">
                            <option value="all" @selected($statusFilter === 'all')>All Statuses</option>
                            <option value="active" @selected($statusFilter === 'active')>Active Only</option>
                            <option value="inactive" @selected($statusFilter === 'inactive')>Inactive Only</option>
                        </select>
                    </div>

                    <div class="relative min-w-0 flex-1">
                        <label for="accounts-search" class="sr-only">Search accounts by name or email</label>
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m0 0A7.5 7.5 0 104.5 4.5a7.5 7.5 0 0012.15 12.15z" />
                        </svg>
                        <input
                            id="accounts-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search by full name or email address..."
                            class="reo-input pl-9"
                        >
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="submit" class="reo-btn reo-btn-secondary transition-colors duration-150">Filter</button>
                        @if($roleFilter !== 'all' || $statusFilter !== 'all' || $search !== '')
                            <a href="{{ route('super_admin.accounts.index') }}" class="reo-btn reo-btn-ghost transition-colors duration-150">Reset</a>
                        @endif
                    </div>
                </form>
            </div>

            @if($users->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No matching accounts"
                        description="No user accounts matched the selected role, status, or search filter."
                    >
                        <a href="{{ route('super_admin.accounts.index') }}" class="reo-btn reo-btn-secondary">
                            View All Accounts
                        </a>
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Desktop 20-Row Ledger --}}
                <div class="reo-ledger-scroll hidden lg:block">
                    <table class="reo-ledger-table">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th">Account Holder</th>
                                <th scope="col" class="reo-ledger-th">Role</th>
                                <th scope="col" class="reo-ledger-th">Profile Details</th>
                                <th scope="col" class="reo-ledger-th">Status</th>
                                <th scope="col" class="reo-ledger-th">Created</th>
                                <th scope="col" class="reo-ledger-th text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($users as $account)
                                @php
                                    $roleEnum = $account->role instanceof \App\Enums\UserRole ? $account->role : \App\Enums\UserRole::from((string) $account->role);
                                    $isSelf = $account->id === $currentUserId;
                                    $editPayload = [
                                        'id' => $account->id,
                                        'first_name' => $account->first_name,
                                        'middle_name' => $account->middle_name ?? '',
                                        'last_name' => $account->last_name,
                                        'email' => $account->email,
                                        'role' => $roleEnum->value,
                                        'is_active' => (bool) $account->is_active,
                                        'title' => $account->committeeMember?->title ?? '',
                                        'position_label' => $account->committeeMember?->position_label ?? '',
                                        'expertise' => $account->reviewer?->expertise ?? '',
                                        'affiliation' => $account->reviewer?->affiliation ?? '',
                                        'show_researcher_identity' => (bool) ($account->reviewer?->show_researcher_identity ?? false),
                                        'is_available' => (bool) ($account->reviewer?->is_available ?? true),
                                        'contact_number' => $account->researcher?->contact_number ?? '',
                                        'affiliation_type' => $account->researcher?->affiliation_type ?? 'internal',
                                    ];
                                @endphp
                                <tr class="reo-ledger-row transition-colors duration-150">
                                    <td class="reo-ledger-td">
                                        <div class="flex items-center gap-2">
                                            <span class="font-semibold text-ink">{{ $account->full_name }}</span>
                                            @if($isSelf)
                                                <span class="reo-code text-[10px]">You</span>
                                            @endif
                                        </div>
                                        <div class="mt-0.5 text-xs text-ink-muted">{{ $account->email }}</div>
                                        @if($account->require_password_change)
                                            <div class="mt-0.5 text-[11px] font-semibold text-status-triage">
                                                Temporary password active (change required on sign-in)
                                            </div>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <span class="reo-status {{ $roleTone($roleEnum->value) }}">
                                            {{ $roleEnum->label() }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td max-w-xs text-xs text-ink-secondary">
                                        @if($roleEnum->value === 'reviewer')
                                            <div class="truncate" title="{{ $account->reviewer?->expertise ?? '' }}">
                                                {{ $account->reviewer?->expertise ?: 'No expertise listed' }}
                                            </div>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 text-ink-muted">
                                                <span>{{ ($account->reviewer?->show_researcher_identity) ? 'Identity Visible' : 'Blind Review (SOP 4.3)' }}</span>
                                                <span aria-hidden="true">&middot;</span>
                                                <span class="reo-tabular">{{ (int) $account->reviewer_assignments_count }} assignment(s)</span>
                                            </div>
                                        @elseif($roleEnum->isStaff())
                                            <div>{{ $account->committeeMember?->position_label ?: $roleEnum->label() }}</div>
                                            @if($account->committeeMember?->title)
                                                <div class="text-ink-muted">{{ $account->committeeMember->title }}</div>
                                            @endif
                                        @elseif($roleEnum->value === 'researcher')
                                            <div class="truncate" title="{{ $account->researcher?->resolved_college_name ?? '' }}">
                                                {{ $account->researcher?->resolved_college_name ?: ucfirst((string) ($account->researcher?->affiliation_type ?? 'Internal')) }}
                                            </div>
                                            @if($account->researcher?->contact_number)
                                                <div class="reo-tabular text-ink-muted">{{ $account->researcher->contact_number }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <span class="reo-status {{ $account->is_active ? 'reo-status-approved' : 'reo-status-action' }}">
                                            {{ $account->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap text-xs text-ink-muted reo-tabular">
                                        {{ $account->created_at?->format('M d, Y') }}
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap text-right">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <button
                                                type="button"
                                                @click='openEditDrawer(@json($editPayload))'
                                                class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                            >
                                                Edit
                                            </button>

                                            @if($isSelf)
                                                <span class="px-2 text-xs text-ink-muted" title="Protected active session account">Self-Protected</span>
                                            @else
                                                <form
                                                    method="POST"
                                                    action="{{ route('super_admin.accounts.toggle', $account) }}"
                                                    @submit.prevent="confirmSubmit($event, {
                                                        title: '{{ $account->is_active ? 'Deactivate Account' : 'Activate Account' }}',
                                                        message: '{{ $account->is_active ? 'Deactivate access and terminate active sessions for ' : 'Restore portal access for ' }}' + @js($account->full_name) + '?',
                                                        confirmText: '{{ $account->is_active ? 'Deactivate' : 'Activate' }}',
                                                        variant: '{{ $account->is_active ? 'danger' : 'success' }}'
                                                    })"
                                                    class="inline"
                                                >
                                                    @csrf
                                                    <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150">
                                                        {{ $account->is_active ? 'Deactivate' : 'Activate' }}
                                                    </button>
                                                </form>

                                                <form
                                                    method="POST"
                                                    action="{{ route('super_admin.accounts.reset_password', $account) }}"
                                                    @submit.prevent="confirmSubmit($event, {
                                                        title: 'Reset Temporary Password',
                                                        message: 'Generate a new 14-character temporary password for ' + @js($account->full_name) + ', revoke their active sessions, and email it to ' + @js($account->email) + '?',
                                                        confirmText: 'Reset & Email',
                                                        variant: 'primary'
                                                    })"
                                                    class="inline"
                                                >
                                                    @csrf
                                                    <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150">
                                                        Reset PW
                                                    </button>
                                                </form>

                                                <form
                                                    method="POST"
                                                    action="{{ route('super_admin.accounts.destroy', $account) }}"
                                                    @submit.prevent="confirmSubmit($event, {
                                                        title: 'Archive User Account',
                                                        message: 'Archive and revoke access for ' + @js($account->full_name) + ' (' + @js($account->email) + ')? Audit history will remain intact.',
                                                        confirmText: 'Archive Account',
                                                        variant: 'danger'
                                                    })"
                                                    class="inline"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button
                                                        type="submit"
                                                        class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                                        aria-label="Archive {{ $account->full_name }}"
                                                        title="Archive account"
                                                    >
                                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                                        </svg>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Responsive Ledger Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach($users as $account)
                        @php
                            $roleEnum = $account->role instanceof \App\Enums\UserRole ? $account->role : \App\Enums\UserRole::from((string) $account->role);
                            $isSelf = $account->id === $currentUserId;
                            $editPayload = [
                                'id' => $account->id,
                                'first_name' => $account->first_name,
                                'middle_name' => $account->middle_name ?? '',
                                'last_name' => $account->last_name,
                                'email' => $account->email,
                                'role' => $roleEnum->value,
                                'is_active' => (bool) $account->is_active,
                                'title' => $account->committeeMember?->title ?? '',
                                'position_label' => $account->committeeMember?->position_label ?? '',
                                'expertise' => $account->reviewer?->expertise ?? '',
                                'affiliation' => $account->reviewer?->affiliation ?? '',
                                'show_researcher_identity' => (bool) ($account->reviewer?->show_researcher_identity ?? false),
                                'is_available' => (bool) ($account->reviewer?->is_available ?? true),
                                'contact_number' => $account->researcher?->contact_number ?? '',
                                'affiliation_type' => $account->researcher?->affiliation_type ?? 'internal',
                            ];
                        @endphp
                        <div class="reo-ledger-mobile-card space-y-3 transition-colors duration-150">
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                <span class="reo-status {{ $roleTone($roleEnum->value) }}">{{ $roleEnum->label() }}</span>
                                <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                <span class="reo-status {{ $account->is_active ? 'reo-status-approved' : 'reo-status-action' }}">
                                    {{ $account->is_active ? 'Active' : 'Inactive' }}
                                </span>
                                @if($isSelf)
                                    <span class="reo-code text-[10px]">You</span>
                                @endif
                            </div>

                            <div class="min-w-0">
                                <div class="font-semibold leading-snug text-ink break-words">{{ $account->full_name }}</div>
                                <div class="mt-0.5 text-xs text-ink-muted break-all">{{ $account->email }}</div>
                                @if($account->require_password_change)
                                    <div class="mt-1 text-xs font-semibold text-status-triage">
                                        Temporary password active (change required on sign-in)
                                    </div>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-ink-muted">
                                <span class="reo-tabular">Joined {{ $account->created_at?->format('M d, Y') }}</span>
                                @if($roleEnum->value === 'reviewer')
                                    <span aria-hidden="true">&middot;</span>
                                    <span>{{ ($account->reviewer?->show_researcher_identity) ? 'Identity Visible' : 'Blind Review (SOP 4.3)' }}</span>
                                    <span aria-hidden="true">&middot;</span>
                                    <span class="reo-tabular">{{ (int) $account->reviewer_assignments_count }} assignment(s)</span>
                                @elseif($roleEnum->isStaff() && $account->committeeMember?->position_label)
                                    <span aria-hidden="true">&middot;</span>
                                    <span class="break-words">{{ $account->committeeMember->position_label }}</span>
                                @elseif($roleEnum->value === 'researcher' && $account->researcher?->resolved_college_name)
                                    <span aria-hidden="true">&middot;</span>
                                    <span class="break-words">{{ $account->researcher->resolved_college_name }}</span>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2 border-t border-hairline-subtle pt-2.5">
                                <button
                                    type="button"
                                    @click='openEditDrawer(@json($editPayload))'
                                    class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                >
                                    Edit
                                </button>

                                @if(! $isSelf)
                                    <form
                                        method="POST"
                                        action="{{ route('super_admin.accounts.toggle', $account) }}"
                                        @submit.prevent="confirmSubmit($event, {
                                            title: '{{ $account->is_active ? 'Deactivate Account' : 'Activate Account' }}',
                                            message: '{{ $account->is_active ? 'Deactivate access for ' : 'Activate access for ' }}' + @js($account->full_name) + '?',
                                            confirmText: '{{ $account->is_active ? 'Deactivate' : 'Activate' }}',
                                            variant: '{{ $account->is_active ? 'danger' : 'success' }}'
                                        })"
                                    >
                                        @csrf
                                        <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150">
                                            {{ $account->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>

                                    <form
                                        method="POST"
                                        action="{{ route('super_admin.accounts.reset_password', $account) }}"
                                        @submit.prevent="confirmSubmit($event, {
                                            title: 'Reset Temporary Password',
                                            message: 'Reset password and email new temporary credentials to ' + @js($account->email) + '?',
                                            confirmText: 'Reset & Email',
                                            variant: 'primary'
                                        })"
                                    >
                                        @csrf
                                        <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150">Reset PW</button>
                                    </form>

                                    <form
                                        method="POST"
                                        action="{{ route('super_admin.accounts.destroy', $account) }}"
                                        @submit.prevent="confirmSubmit($event, {
                                            title: 'Archive Account',
                                            message: 'Archive ' + @js($account->full_name) + '?',
                                            confirmText: 'Archive',
                                            variant: 'danger'
                                        })"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm text-status-action transition-colors duration-150">Archive</button>
                                    </form>
                                @else
                                    <span class="text-xs text-ink-muted">Self-protected active session</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                @if($users->hasPages())
                    <div class="border-t border-hairline-subtle px-4 py-3">
                        {{ $users->links() }}
                    </div>
                @endif
            @endif
        </div>

        {{-- Slide-Over Provision Account Drawer --}}
        <div
            x-show="createOpen"
            x-cloak
            x-transition:enter="transition-opacity ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50"
            role="dialog"
            aria-modal="true"
            aria-labelledby="provision-drawer-title"
            @keydown.escape.window="if (createOpen) closeDrawers()"
        >
            <div
                x-show="createOpen"
                x-transition:enter="transition-opacity ease-out duration-180"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="closeDrawers()"
                class="reo-scrim"
            ></div>

            <div
                x-show="createOpen"
                x-transition:enter="transform transition ease-out duration-200"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transform transition ease-in duration-150"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="reo-drawer w-full max-w-full sm:max-w-lg"
            >
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-hairline bg-surface-card px-5 py-4">
                    <div class="min-w-0 flex-1">
                        <h2 id="provision-drawer-title" class="text-base font-bold text-ink">Provision Staff or Reviewer Account</h2>
                        <p class="mt-0.5 text-xs text-ink-muted">Generates a 14-character temporary password emailed to the user.</p>
                    </div>
                    <button type="button" @click="closeDrawers()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('super_admin.accounts.store') }}" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    <input type="hidden" name="_drawer_mode" value="create">

                    <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="create-first-name" class="reo-label">First Name</label>
                                <input id="create-first-name" type="text" name="first_name" value="{{ old('first_name') }}" required maxlength="100" class="reo-input">
                            </div>
                            <div>
                                <label for="create-last-name" class="reo-label">Last Name</label>
                                <input id="create-last-name" type="text" name="last_name" value="{{ old('last_name') }}" required maxlength="100" class="reo-input">
                            </div>
                        </div>

                        <div>
                            <label for="create-middle-name" class="reo-label">Middle Name (Optional)</label>
                            <input id="create-middle-name" type="text" name="middle_name" value="{{ old('middle_name') }}" maxlength="100" class="reo-input">
                        </div>

                        <div>
                            <label for="create-email" class="reo-label">Institutional Email</label>
                            <input id="create-email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" placeholder="name@wmsu.edu.ph" class="reo-input">
                        </div>

                        <div>
                            <label for="create-role" class="reo-label">Assigned Governance Role</label>
                            <select id="create-role" name="role" x-model="createRole" required class="reo-select">
                                @foreach($provisionableRoles as $pRole)
                                    <option value="{{ $pRole->value }}">{{ $pRole->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Staff-Specific Fields (admin | chair | super_admin) --}}
                        <div
                            x-show="['admin', 'chair', 'super_admin'].includes(createRole)"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="space-y-4 border-t border-hairline-subtle pt-4"
                        >
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Committee Officer Profile</p>
                            <div>
                                <label for="create-title" class="reo-label">Honorific / Title (Optional)</label>
                                <input id="create-title" type="text" name="title" value="{{ old('title') }}" maxlength="100" placeholder="Dr., Prof., RN, PhD" class="reo-input">
                            </div>
                            <div>
                                <label for="create-position-label" class="reo-label">Official Position Label</label>
                                <input id="create-position-label" type="text" name="position_label" value="{{ old('position_label') }}" maxlength="150" placeholder="REO Chair, Staff Secretary" class="reo-input">
                            </div>
                        </div>

                        {{-- Reviewer-Specific Fields --}}
                        <div
                            x-show="createRole === 'reviewer'"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="space-y-4 border-t border-hairline-subtle pt-4"
                        >
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Ethics Reviewer Profile</p>
                            <div>
                                <label for="create-expertise" class="reo-label">Domain Expertise</label>
                                <textarea id="create-expertise" name="expertise" rows="3" maxlength="1000" placeholder="Clinical research, public health, educational psychology, indigenous studies..." class="reo-textarea">{{ old('expertise') }}</textarea>
                            </div>
                            <div>
                                <label for="create-affiliation" class="reo-label">College / Institutional Affiliation</label>
                                <input id="create-affiliation" type="text" name="affiliation" value="{{ old('affiliation') }}" maxlength="255" placeholder="WMSU College of Medicine or External Member" class="reo-input">
                            </div>

                            <div class="space-y-3 rounded-lg bg-surface-muted/70 p-3.5">
                                <input type="hidden" name="show_researcher_identity" value="0">
                                <label class="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm">
                                    <input
                                        type="checkbox"
                                        name="show_researcher_identity"
                                        value="1"
                                        @checked(old('show_researcher_identity', false))
                                        class="mt-0.5 h-4 w-4 shrink-0 accent-crimson"
                                    >
                                    <span>
                                        <span class="block font-semibold text-ink">Allow Researcher Identity Visibility</span>
                                        <span class="block text-xs text-ink-muted">Leave unchecked by default to enforce SOP 4.3 Blind Evaluation.</span>
                                    </span>
                                </label>

                                <input type="hidden" name="is_available" value="0">
                                <label class="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm">
                                    <input
                                        type="checkbox"
                                        name="is_available"
                                        value="1"
                                        @checked(old('is_available', true))
                                        class="mt-0.5 h-4 w-4 shrink-0 accent-crimson"
                                    >
                                    <span>
                                        <span class="block font-semibold text-ink">Available for Reviewer Assignments</span>
                                        <span class="block text-xs text-ink-muted">Makes this reviewer selectable during Secretariat assignment.</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                        <button type="button" @click="closeDrawers()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                        <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150">Create Account</button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Slide-Over Edit Account Drawer --}}
        <div
            x-show="editOpen"
            x-cloak
            x-transition:enter="transition-opacity ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50"
            role="dialog"
            aria-modal="true"
            aria-labelledby="edit-account-drawer-title"
            @keydown.escape.window="if (editOpen) closeDrawers()"
        >
            <div
                x-show="editOpen"
                x-transition:enter="transition-opacity ease-out duration-180"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="closeDrawers()"
                class="reo-scrim"
            ></div>

            <div
                x-show="editOpen"
                x-transition:enter="transform transition ease-out duration-200"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transform transition ease-in duration-150"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="reo-drawer w-full max-w-full sm:max-w-lg"
            >
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-hairline bg-surface-card px-5 py-4">
                    <div class="min-w-0 flex-1">
                        <h2 id="edit-account-drawer-title" class="text-base font-bold text-ink">Edit User Account</h2>
                        <p class="mt-0.5 text-xs text-ink-muted break-all" x-text="editForm.email"></p>
                    </div>
                    <button type="button" @click="closeDrawers()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" :action="editActionUrl" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    @method('PATCH')

                    <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                        <div
                            x-show="isEditingSelf"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="flex items-start gap-2.5 rounded-xl bg-amber-50/80 p-3.5 text-xs text-ink-secondary"
                        >
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-status-triage" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-status-triage">Self-protection active</p>
                                <p class="mt-0.5 text-ink-secondary">Your own role and active status cannot be downgraded here.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="edit-first-name" class="reo-label">First Name</label>
                                <input id="edit-first-name" type="text" name="first_name" x-model="editForm.first_name" required maxlength="100" class="reo-input">
                            </div>
                            <div>
                                <label for="edit-last-name" class="reo-label">Last Name</label>
                                <input id="edit-last-name" type="text" name="last_name" x-model="editForm.last_name" required maxlength="100" class="reo-input">
                            </div>
                        </div>

                        <div>
                            <label for="edit-middle-name" class="reo-label">Middle Name (Optional)</label>
                            <input id="edit-middle-name" type="text" name="middle_name" x-model="editForm.middle_name" maxlength="100" class="reo-input">
                        </div>

                        <div>
                            <label for="edit-email" class="reo-label">Email Address</label>
                            <input id="edit-email" type="email" name="email" x-model="editForm.email" required maxlength="255" class="reo-input">
                        </div>

                        <div>
                            <label for="edit-role" class="reo-label">Role</label>
                            <template x-if="isEditingSelf">
                                <div>
                                    <input type="hidden" name="role" :value="editForm.role">
                                    <input type="text" value="Super Administrator" disabled class="reo-input">
                                </div>
                            </template>
                            <template x-if="!isEditingSelf">
                                <select id="edit-role" name="role" x-model="editForm.role" required class="reo-select">
                                    @foreach($roles as $r)
                                        <option value="{{ $r->value }}">{{ $r->label() }}</option>
                                    @endforeach
                                </select>
                            </template>
                        </div>

                        <div
                            x-show="!isEditingSelf"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100"
                            x-transition:leave-end="opacity-0"
                        >
                            <input type="hidden" name="is_active" value="0">
                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_active" value="1" x-model="editForm.is_active" class="h-4 w-4 accent-crimson">
                                <span>Account Active (can sign in)</span>
                            </label>
                        </div>

                        {{-- Staff Fields --}}
                        <div
                            x-show="['admin', 'chair', 'super_admin'].includes(editForm.role)"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="space-y-4 border-t border-hairline-subtle pt-4"
                        >
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Committee Officer Profile</p>
                            <div>
                                <label for="edit-title" class="reo-label">Honorific / Title</label>
                                <input id="edit-title" type="text" name="title" x-model="editForm.title" maxlength="100" class="reo-input">
                            </div>
                            <div>
                                <label for="edit-position-label" class="reo-label">Official Position Label</label>
                                <input id="edit-position-label" type="text" name="position_label" x-model="editForm.position_label" maxlength="150" class="reo-input">
                            </div>
                        </div>

                        {{-- Reviewer Fields --}}
                        <div
                            x-show="editForm.role === 'reviewer'"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="space-y-4 border-t border-hairline-subtle pt-4"
                        >
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Ethics Reviewer Profile</p>
                            <div>
                                <label for="edit-expertise" class="reo-label">Domain Expertise</label>
                                <textarea id="edit-expertise" name="expertise" x-model="editForm.expertise" rows="3" maxlength="1000" class="reo-textarea"></textarea>
                            </div>
                            <div>
                                <label for="edit-affiliation" class="reo-label">Affiliation</label>
                                <input id="edit-affiliation" type="text" name="affiliation" x-model="editForm.affiliation" maxlength="255" class="reo-input">
                            </div>
                            <div class="space-y-3 rounded-lg bg-surface-muted/70 p-3.5">
                                <input type="hidden" name="show_researcher_identity" value="0">
                                <label class="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm">
                                    <input type="checkbox" name="show_researcher_identity" value="1" x-model="editForm.show_researcher_identity" class="mt-0.5 h-4 w-4 shrink-0 accent-crimson">
                                    <span>
                                        <span class="block font-semibold text-ink">Allow Researcher Identity Visibility</span>
                                        <span class="block text-xs text-ink-muted">Unchecked enforces SOP 4.3 Blind Evaluation.</span>
                                    </span>
                                </label>
                                <input type="hidden" name="is_available" value="0">
                                <label class="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm">
                                    <input type="checkbox" name="is_available" value="1" x-model="editForm.is_available" class="mt-0.5 h-4 w-4 shrink-0 accent-crimson">
                                    <span class="font-semibold text-ink">Available for New Assignments</span>
                                </label>
                            </div>
                        </div>

                        {{-- Researcher Fields --}}
                        <div
                            x-show="editForm.role === 'researcher'"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="space-y-4 border-t border-hairline-subtle pt-4"
                        >
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Researcher Profile</p>
                            <div>
                                <label for="edit-affiliation-type" class="reo-label">Affiliation Type</label>
                                <select id="edit-affiliation-type" name="affiliation_type" x-model="editForm.affiliation_type" class="reo-select">
                                    <option value="internal">Internal (WMSU)</option>
                                    <option value="external">External Researcher</option>
                                </select>
                            </div>
                            <div>
                                <label for="edit-contact-number" class="reo-label">Contact Number</label>
                                <input id="edit-contact-number" type="text" name="contact_number" x-model="editForm.contact_number" maxlength="32" class="reo-input">
                            </div>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                        <button type="button" @click="closeDrawers()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                        <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoAccountsGovernance', (cfg) => ({
                currentUserId: Number(cfg.currentUserId || 0),
                updateUrlTemplate: cfg.updateUrlTemplate,
                createOpen: Boolean(cfg.openCreateOnLoad),
                editOpen: false,
                createRole: @json(old('role', 'admin')),
                editForm: {
                    id: null,
                    first_name: '',
                    middle_name: '',
                    last_name: '',
                    email: '',
                    role: 'admin',
                    is_active: true,
                    title: '',
                    position_label: '',
                    expertise: '',
                    affiliation: '',
                    show_researcher_identity: false,
                    is_available: true,
                    contact_number: '',
                    affiliation_type: 'internal',
                },

                get editActionUrl() {
                    return this.editForm.id
                        ? this.updateUrlTemplate.replace('__ID__', encodeURIComponent(this.editForm.id))
                        : '#';
                },

                get isEditingSelf() {
                    return Number(this.editForm.id) === this.currentUserId;
                },

                openCreateDrawer() {
                    this.editOpen = false;
                    this.createOpen = true;
                },

                openEditDrawer(payload) {
                    this.createOpen = false;
                    this.editForm = Object.assign({
                        id: null,
                        first_name: '',
                        middle_name: '',
                        last_name: '',
                        email: '',
                        role: 'admin',
                        is_active: true,
                        title: '',
                        position_label: '',
                        expertise: '',
                        affiliation: '',
                        show_researcher_identity: false,
                        is_available: true,
                        contact_number: '',
                        affiliation_type: 'internal',
                    }, payload || {});
                    this.editOpen = true;
                },

                closeDrawers() {
                    this.createOpen = false;
                    this.editOpen = false;
                },

                async confirmSubmit(event, options) {
                    const ok = await window.reoConfirm({
                        title: options.title || 'Confirm Action',
                        message: options.message || 'Are you sure you want to proceed?',
                        confirmText: options.confirmText || 'Confirm',
                        cancelText: 'Cancel',
                        variant: options.variant || 'primary',
                    });
                    if (ok) {
                        event.target.submit();
                    }
                },
            }));
        });
    </script>
</x-layouts.app>
