@php
    $directoryMap = [];
    foreach ($researchers->items() as $user) {
        $profile = $user->researcher;
        $directoryMap[$user->id] = [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name ?? '',
            'last_name' => $user->last_name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'affiliation_type' => $profile?->affiliation_type ?? 'internal',
            'college_id' => $profile?->college_id ? (string) $profile->college_id : '',
            'department_id' => $profile?->department_id ? (string) $profile->department_id : '',
            'program_id' => $profile?->program_id ? (string) $profile->program_id : '',
            'college_name' => $profile?->college_name ?? '',
            'department_name' => $profile?->department_name ?? '',
            'program_name' => $profile?->program_name ?? '',
            'contact_number' => $profile?->contact_number ?? '',
            'update_url' => route('secretariat.directory.update', $user),
        ];
    }

    $departmentsPayload = $departments->map(fn ($d) => [
        'id' => (string) $d->id,
        'college_id' => (string) $d->college_id,
        'name' => $d->name,
    ])->values()->all();

    $programsPayload = $programs->map(fn ($p) => [
        'id' => (string) $p->id,
        'department_id' => (string) $p->department_id,
        'name' => $p->name,
    ])->values()->all();
@endphp

<x-layouts.app title="Researcher Directory" subtitle="Manage registered researcher accounts, institutional affiliations, and portal access">
    <script>
        window.reoResearcherDirectory = function (config) {
            return {
                records: config.records || {},
                departments: config.departments || [],
                programs: config.programs || [],
                drawerOpen: false,
                formAction: '',
                form: {
                    first_name: '',
                    middle_name: '',
                    last_name: '',
                    email: '',
                    affiliation_type: 'internal',
                    college_id: '',
                    department_id: '',
                    program_id: '',
                    college_name: '',
                    department_name: '',
                    program_name: '',
                    contact_number: '',
                },

                get filteredDepartments() {
                    if (!this.form.college_id) return this.departments;
                    return this.departments.filter((d) => String(d.college_id) === String(this.form.college_id));
                },

                get filteredPrograms() {
                    if (!this.form.department_id) return this.programs;
                    return this.programs.filter((p) => String(p.department_id) === String(this.form.department_id));
                },

                openEdit(userId) {
                    const rec = this.records[String(userId)];
                    if (!rec) return;
                    this.formAction = rec.update_url;
                    this.form = {
                        first_name: rec.first_name || '',
                        middle_name: rec.middle_name || '',
                        last_name: rec.last_name || '',
                        email: rec.email || '',
                        affiliation_type: rec.affiliation_type || 'internal',
                        college_id: rec.college_id || '',
                        department_id: rec.department_id || '',
                        program_id: rec.program_id || '',
                        college_name: rec.college_name || '',
                        department_name: rec.department_name || '',
                        program_name: rec.program_name || '',
                        contact_number: rec.contact_number || '',
                    };
                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                closeEdit() {
                    this.drawerOpen = false;
                    document.documentElement.classList.remove('overflow-hidden');
                },

                onCollegeChange() {
                    if (this.form.department_id && !this.filteredDepartments.some((d) => String(d.id) === String(this.form.department_id))) {
                        this.form.department_id = '';
                        this.form.program_id = '';
                    }
                },

                onDepartmentChange() {
                    if (this.form.program_id && !this.filteredPrograms.some((p) => String(p.id) === String(this.form.program_id))) {
                        this.form.program_id = '';
                    }
                },
            };
        };
    </script>

    <div
        x-data="reoResearcherDirectory({
            records: @js($directoryMap),
            departments: @js($departmentsPayload),
            programs: @js($programsPayload),
        })"
        @keydown.escape.window="if (drawerOpen) closeEdit()"
        class="space-y-5"
    >
        {{-- Filter Tabs & Search --}}
        <div class="reo-card">
            <div class="reo-tabs px-4 overflow-x-auto no-scrollbar whitespace-nowrap" role="tablist" aria-label="Researcher status filter">
                @foreach (['all' => 'All Researchers', 'active' => 'Active', 'inactive' => 'Inactive'] as $key => $label)
                    @php
                        $isActive = $statusFilter === $key;
                        $countVal = $key === 'all' ? $counts['total'] : $counts[$key];
                    @endphp
                    <a
                        href="{{ route('secretariat.directory.index', array_filter(['status' => $key === 'all' ? null : $key, 'search' => $search])) }}"
                        role="tab"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        class="reo-tab transition-colors duration-150 {{ $isActive ? 'reo-tab-active' : '' }}"
                    >
                        <span>{{ $label }}</span>
                        <span class="reo-tabular text-xs font-bold {{ $isActive ? 'text-crimson' : 'text-ink-muted' }}">
                            ({{ number_format((int) $countVal) }})
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <form method="GET" action="{{ route('secretariat.directory.index') }}" class="flex flex-1 flex-col sm:flex-row items-stretch sm:items-center gap-2.5 max-w-2xl">
                    @if ($statusFilter !== 'all')
                        <input type="hidden" name="status" value="{{ $statusFilter }}">
                    @endif
                    <div class="relative flex-1 min-w-0">
                        <label for="directory-search" class="sr-only">Search researchers</label>
                        <svg class="w-4 h-4 text-ink-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                        </svg>
                        <input
                            id="directory-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search name, email, college, department, program..."
                            class="reo-input pl-9"
                        >
                    </div>
                    <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] transition-colors duration-150">Search</button>
                    @if ($search !== '')
                        <a href="{{ route('secretariat.directory.index', array_filter(['status' => $statusFilter === 'all' ? null : $statusFilter])) }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">Reset</a>
                    @endif
                </form>

                <p class="text-xs text-ink-muted reo-tabular shrink-0">
                    Showing {{ $researchers->firstItem() ?? 0 }} to {{ $researchers->lastItem() ?? 0 }} of {{ number_format($researchers->total()) }} accounts
                </p>
            </div>
        </div>

        {{-- Researcher Accounts Ledger --}}
        <div class="reo-ledger-wrap">
            @if ($researchers->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No researcher accounts found"
                        description="Adjust your search term or status filter to view registered principal investigators."
                    />
                </div>
            @else
                <div class="hidden lg:block reo-ledger-scroll">
                    <table class="reo-ledger-table">
                        <thead>
                            <tr>
                                <th class="reo-ledger-th">Researcher</th>
                                <th class="reo-ledger-th">Affiliation &amp; Academic Unit</th>
                                <th class="reo-ledger-th">Contact</th>
                                <th class="reo-ledger-th">Protocols</th>
                                <th class="reo-ledger-th">Account Status</th>
                                <th class="reo-ledger-th text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($researchers as $user)
                                @php $profile = $user->researcher; @endphp
                                <tr class="reo-ledger-row transition-colors duration-150">
                                    <td class="reo-ledger-td">
                                        <p class="font-semibold text-ink">{{ $user->full_name }}</p>
                                        <p class="text-xs text-ink-muted mt-0.5">{{ $user->email }}</p>
                                    </td>
                                    <td class="reo-ledger-td max-w-sm">
                                        <p class="text-xs font-semibold text-ink-secondary uppercase tracking-wider">
                                            {{ ($profile?->affiliation_type ?? 'internal') === 'external' ? 'External Investigator' : 'WMSU Internal' }}
                                        </p>
                                        <p class="text-xs text-ink-muted truncate mt-0.5" title="{{ $profile?->resolved_college_name ?? 'Unspecified' }}">
                                            {{ $profile?->resolved_college_name ?: 'Unspecified College / Institution' }}
                                            @if ($profile?->resolved_department_name)
                                                &middot; {{ $profile->resolved_department_name }}
                                            @endif
                                        </p>
                                    </td>
                                    <td class="reo-ledger-td text-xs text-ink-secondary reo-tabular whitespace-nowrap">
                                        {{ $profile?->contact_number ?: 'Not provided' }}
                                    </td>
                                    <td class="reo-ledger-td text-sm font-semibold text-ink reo-tabular">
                                        {{ number_format((int) ($profile?->protocols_count ?? 0)) }}
                                    </td>
                                    <td class="reo-ledger-td">
                                        <span class="reo-status {{ $user->is_active ? 'reo-status-approved' : 'reo-status-action' }}">
                                            {{ $user->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td text-right whitespace-nowrap">
                                        <div class="inline-flex items-center justify-end gap-2">
                                            <button
                                                type="button"
                                                @click="openEdit({{ $user->id }})"
                                                class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                            >
                                                Edit
                                            </button>

                                            <form
                                                method="POST"
                                                action="{{ route('secretariat.directory.toggle', $user) }}"
                                                @submit.prevent="window.reoConfirm({
                                                    title: '{{ $user->is_active ? 'Deactivate Researcher Account' : 'Activate Researcher Account' }}',
                                                    message: '{{ $user->is_active ? 'Deactivating' : 'Activating' }} {{ addslashes($user->full_name) }} will immediately {{ $user->is_active ? 'suspend' : 'restore' }} portal login access.',
                                                    confirmText: '{{ $user->is_active ? 'Deactivate' : 'Activate' }}',
                                                    variant: '{{ $user->is_active ? 'danger' : 'success' }}'
                                                }).then(ok => { if (ok) $el.submit(); })"
                                            >
                                                @csrf
                                                <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150">
                                                    {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            </form>

                                            <form
                                                method="POST"
                                                action="{{ route('secretariat.directory.destroy', $user) }}"
                                                @submit.prevent="window.reoConfirm({
                                                    title: 'Archive Researcher Account',
                                                    message: 'Archive {{ addslashes($user->full_name) }}? This soft-deletes the account and disables sign-in while preserving historical protocol records.',
                                                    confirmText: 'Archive Account',
                                                    variant: 'danger'
                                                }).then(ok => { if (ok) $el.submit(); })"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm text-status-action transition-colors duration-150">
                                                    Archive
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Cards --}}
                <div class="lg:hidden divide-y divide-hairline-subtle">
                    @foreach ($researchers as $user)
                        @php $profile = $user->researcher; @endphp
                        <div class="reo-ledger-mobile-card space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-x-2.5 gap-y-1">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                                    {{ ($profile?->affiliation_type ?? 'internal') === 'external' ? 'External Investigator' : 'WMSU Internal' }}
                                </span>
                                <span class="reo-status {{ $user->is_active ? 'reo-status-approved' : 'reo-status-action' }}">
                                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </div>

                            <div class="min-w-0 space-y-0.5">
                                <p class="font-semibold text-ink text-sm leading-snug break-words">{{ $user->full_name }}</p>
                                <p class="text-xs text-ink-muted break-all">{{ $user->email }}</p>
                            </div>

                            <div class="grid grid-cols-2 gap-3 text-xs p-3 rounded-xl bg-surface-muted/75">
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Affiliation</span>
                                    <span class="font-medium text-ink break-words block mt-0.5">{{ $profile?->resolved_college_name ?: 'Unspecified' }}</span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Protocols</span>
                                    <span class="font-medium text-ink reo-tabular block mt-0.5">{{ number_format((int) ($profile?->protocols_count ?? 0)) }}</span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <button type="button" @click="openEdit({{ $user->id }})" class="reo-btn reo-btn-secondary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150">Edit</button>
                                <form
                                    method="POST"
                                    action="{{ route('secretariat.directory.toggle', $user) }}"
                                    class="flex-1"
                                    @submit.prevent="window.reoConfirm({
                                        title: '{{ $user->is_active ? 'Deactivate Account' : 'Activate Account' }}',
                                        message: 'Confirm status change for {{ addslashes($user->full_name) }}?',
                                        confirmText: '{{ $user->is_active ? 'Deactivate' : 'Activate' }}',
                                        variant: '{{ $user->is_active ? 'danger' : 'success' }}'
                                    }).then(ok => { if (ok) $el.submit(); })"
                                >
                                    @csrf
                                    <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm w-full min-h-[44px] transition-colors duration-150">
                                        {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                                <form
                                    method="POST"
                                    action="{{ route('secretariat.directory.destroy', $user) }}"
                                    @submit.prevent="window.reoConfirm({
                                        title: 'Archive Account',
                                        message: 'Archive {{ addslashes($user->full_name) }}? Historical protocol records remain intact.',
                                        confirmText: 'Archive',
                                        variant: 'danger'
                                    }).then(ok => { if (ok) $el.submit(); })"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm min-h-[44px] text-status-action transition-colors duration-150">Archive</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($researchers->hasPages())
                    <div class="px-4 py-3 border-t border-hairline-subtle bg-surface-50">
                        {{ $researchers->links() }}
                    </div>
                @endif
            @endif
        </div>

        {{-- Edit Researcher Slide-Over Drawer --}}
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
                class="fixed inset-0 z-50"
                role="dialog"
                aria-modal="true"
                aria-labelledby="edit-researcher-title"
            >
                <div
                    x-show="drawerOpen"
                    x-transition:enter="transition-opacity ease-out duration-180"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition-opacity ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="reo-scrim"
                    @click="closeEdit()"
                ></div>

                <aside
                    x-show="drawerOpen"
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
                            <h2 id="edit-researcher-title" class="font-heading text-base font-bold text-ink">Edit Researcher Profile</h2>
                            <p class="text-xs text-ink-muted mt-0.5">Update identity and institutional affiliation details.</p>
                        </div>
                        <button type="button" @click="closeEdit()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form method="POST" :action="formAction" class="flex-1 flex flex-col min-h-0">
                        @csrf
                        @method('PATCH')

                        <div class="flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5 pb-8 space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label for="dir-first-name" class="reo-label">First Name</label>
                                    <input id="dir-first-name" type="text" name="first_name" x-model="form.first_name" required class="reo-input">
                                </div>
                                <div>
                                    <label for="dir-middle-name" class="reo-label">Middle Name</label>
                                    <input id="dir-middle-name" type="text" name="middle_name" x-model="form.middle_name" class="reo-input">
                                </div>
                            </div>

                            <div>
                                <label for="dir-last-name" class="reo-label">Last Name</label>
                                <input id="dir-last-name" type="text" name="last_name" x-model="form.last_name" required class="reo-input">
                            </div>

                            <div>
                                <label for="dir-email" class="reo-label">Email Address</label>
                                <input id="dir-email" type="email" name="email" x-model="form.email" required class="reo-input">
                            </div>

                            <div>
                                <label for="dir-contact" class="reo-label">Contact Number</label>
                                <input id="dir-contact" type="text" name="contact_number" x-model="form.contact_number" class="reo-input reo-tabular">
                            </div>

                            <div class="pt-3 border-t border-hairline-subtle space-y-3.5">
                                <div>
                                    <label for="dir-affiliation" class="reo-label">Affiliation Type</label>
                                    <select id="dir-affiliation" name="affiliation_type" x-model="form.affiliation_type" class="reo-select">
                                        <option value="internal">WMSU Internal Researcher</option>
                                        <option value="external">External Researcher / Institution</option>
                                    </select>
                                </div>

                                <template x-if="form.affiliation_type === 'internal'">
                                    <div class="space-y-3.5">
                                        <div>
                                            <label for="dir-college-id" class="reo-label">College</label>
                                            <select id="dir-college-id" name="college_id" x-model="form.college_id" @change="onCollegeChange()" class="reo-select">
                                                <option value="">Select College</option>
                                                @foreach ($colleges as $college)
                                                    <option value="{{ $college->id }}">{{ $college->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label for="dir-dept-id" class="reo-label">Department</label>
                                            <select id="dir-dept-id" name="department_id" x-model="form.department_id" @change="onDepartmentChange()" class="reo-select">
                                                <option value="">Select Department</option>
                                                <template x-for="dept in filteredDepartments" :key="dept.id">
                                                    <option :value="dept.id" x-text="dept.name"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div>
                                            <label for="dir-prog-id" class="reo-label">Program</label>
                                            <select id="dir-prog-id" name="program_id" x-model="form.program_id" class="reo-select">
                                                <option value="">Select Program</option>
                                                <template x-for="prog in filteredPrograms" :key="prog.id">
                                                    <option :value="prog.id" x-text="prog.name"></option>
                                                </template>
                                            </select>
                                        </div>
                                    </div>
                                </template>

                                <template x-if="form.affiliation_type === 'external'">
                                    <div class="space-y-3.5">
                                        <div>
                                            <label for="dir-ext-college" class="reo-label">Institution / Organization</label>
                                            <input id="dir-ext-college" type="text" name="college_name" x-model="form.college_name" class="reo-input">
                                        </div>
                                        <div>
                                            <label for="dir-ext-dept" class="reo-label">Unit / Department</label>
                                            <input id="dir-ext-dept" type="text" name="department_name" x-model="form.department_name" class="reo-input">
                                        </div>
                                        <div>
                                            <label for="dir-ext-prog" class="reo-label">Program / Position</label>
                                            <input id="dir-ext-prog" type="text" name="program_name" x-model="form.program_name" class="reo-input">
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div class="px-4 sm:px-5 py-4 pb-6 sm:pb-4 border-t border-hairline bg-surface-50 flex items-center justify-end gap-2.5 shrink-0">
                            <button type="button" @click="closeEdit()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                            <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150">Save Changes</button>
                        </div>
                    </form>
                </aside>
            </div>
        </template>
    </div>
</x-layouts.app>
