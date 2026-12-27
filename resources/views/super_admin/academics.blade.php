@php
    $academicsConfig = [
        'collegeStoreUrl' => route('super_admin.academics.colleges.store'),
        'collegeUpdateUrl' => route('super_admin.academics.colleges.update', ['college' => '__ID__']),
        'deptStoreUrl' => route('super_admin.academics.departments.store'),
        'deptUpdateUrl' => route('super_admin.academics.departments.update', ['department' => '__ID__']),
        'programStoreUrl' => route('super_admin.academics.programs.store'),
        'programUpdateUrl' => route('super_admin.academics.programs.update', ['program' => '__ID__']),
        'initialCollegeIds' => $colleges->take(2)->pluck('id')->values()->all(),
    ];
@endphp

<x-layouts.app
    title="Academic Structure"
    subtitle="Maintain the WMSU College, Department, and Academic Program hierarchy for researcher onboarding."
>
    <x-slot:actions>
        <div class="flex items-center gap-2">
            <button
                type="button"
                onclick="window.dispatchEvent(new CustomEvent('reo:academic-add', { detail: { type: 'program' } }))"
                class="reo-btn reo-btn-secondary reo-btn-sm hidden transition-colors duration-150 md:inline-flex"
            >
                Add Program
            </button>
            <button
                type="button"
                onclick="window.dispatchEvent(new CustomEvent('reo:academic-add', { detail: { type: 'department' } }))"
                class="reo-btn reo-btn-secondary reo-btn-sm hidden transition-colors duration-150 md:inline-flex"
            >
                Add Department
            </button>
            <button
                type="button"
                onclick="window.dispatchEvent(new CustomEvent('reo:academic-add', { detail: { type: 'college' } }))"
                class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] px-2.5 transition-colors duration-150 sm:px-3.5"
                aria-label="Add College"
                title="Add College"
            >
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                </svg>
                <span class="hidden sm:inline">Add College</span>
            </button>
        </div>
    </x-slot:actions>

    <div
        x-data="reoAcademicsManager(@js($academicsConfig))"
        @reo:academic-add.window="handleHeaderAdd($event.detail?.type)"
        class="space-y-6"
    >
        {{-- Compact Mobile Quick-Add Bar (< md) --}}
        <div class="flex flex-wrap items-center gap-2 md:hidden">
            <button
                type="button"
                @click="openCollegeCreate()"
                class="reo-btn reo-btn-primary reo-btn-sm flex-1 transition-colors duration-150"
            >
                + College
            </button>
            <button
                type="button"
                @click="openDepartmentCreate()"
                class="reo-btn reo-btn-secondary reo-btn-sm flex-1 transition-colors duration-150"
            >
                + Department
            </button>
            <button
                type="button"
                @click="openProgramCreate()"
                class="reo-btn reo-btn-secondary reo-btn-sm flex-1 transition-colors duration-150"
            >
                + Program
            </button>
        </div>

        @if($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50/80 p-4">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-status-action" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-status-action">Please correct the following validation errors:</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-ink-secondary break-words">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        {{-- Academic Stats Strip --}}
        <div class="reo-kpi-strip grid-cols-2 gap-px bg-hairline-subtle lg:grid-cols-4">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Colleges</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) ($stats['colleges'] ?? 0)) }}</div>
                <p class="reo-tabular mt-1 text-xs text-ink-muted">{{ number_format((int) ($stats['active_colleges'] ?? 0)) }} active</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Departments</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) ($stats['departments'] ?? 0)) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Mapped under parent colleges</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Academic Programs</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) ($stats['programs'] ?? 0)) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Selectable on registration</p>
            </div>
            <div class="reo-kpi-cell flex flex-col justify-center gap-2 bg-surface-card">
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="expandAll(@js($colleges->pluck('id')->all()))" class="reo-btn reo-btn-secondary reo-btn-sm flex-1 transition-colors duration-150">
                        Expand All
                    </button>
                    <button type="button" @click="collapseAll()" class="reo-btn reo-btn-ghost reo-btn-sm flex-1 transition-colors duration-150">
                        Collapse All
                    </button>
                </div>
            </div>
        </div>

        {{-- Hierarchical Ledger --}}
        @if($colleges->isEmpty())
            <div class="reo-card p-8">
                <x-ui.empty-state
                    title="No colleges configured"
                    description="Start by creating a university college, then add its departments and degree programs."
                >
                    <button type="button" @click="openCollegeCreate()" class="reo-btn reo-btn-primary">
                        Add First College
                    </button>
                </x-ui.empty-state>
            </div>
        @else
            <div class="space-y-3">
                @foreach($colleges as $college)
                    @php
                        $collegePayload = [
                            'id' => $college->id,
                            'name' => $college->name,
                            'code' => $college->code,
                            'color_assign' => $college->color_assign ?: '#8B0000',
                            'is_active' => (bool) $college->is_active,
                        ];
                    @endphp
                    <section class="reo-card overflow-hidden">
                        {{-- Level 1: College Row --}}
                        <div class="flex flex-col gap-3 px-4 py-3.5 transition-colors duration-150 hover:bg-surface-50/70 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <button
                                type="button"
                                @click="toggleCollege({{ $college->id }})"
                                :aria-expanded="isCollegeOpen({{ $college->id }})"
                                class="flex min-h-[44px] min-w-0 flex-1 items-start gap-3 text-left sm:items-center"
                            >
                                <svg
                                    class="mt-1 h-4 w-4 shrink-0 text-ink-muted transition-transform duration-150 sm:mt-0"
                                    :class="isCollegeOpen({{ $college->id }}) ? 'rotate-90 text-crimson' : ''"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    aria-hidden="true"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                                </svg>
                                <span
                                    class="mt-1 h-3.5 w-3.5 shrink-0 rounded-sm ring-1 ring-inset ring-black/10 sm:mt-0"
                                    style="background-color: {{ $college->color_assign ?: '#8B0000' }};"
                                    aria-hidden="true"
                                ></span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="reo-code">{{ $college->code }}</span>
                                        <span class="reo-status {{ $college->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                            {{ $college->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </div>
                                    <div class="mt-1 font-bold leading-snug text-ink break-words">{{ $college->name }}</div>
                                    <p class="reo-tabular mt-0.5 text-xs text-ink-muted">
                                        {{ (int) $college->departments_count }} department(s) &middot; {{ (int) $college->researchers_count }} researcher(s)
                                    </p>
                                </div>
                            </button>

                            <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="openDepartmentCreate({{ $college->id }})"
                                    class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                >
                                    + Department
                                </button>
                                <button
                                    type="button"
                                    @click='openCollegeEdit(@json($collegePayload))'
                                    class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150"
                                >
                                    Edit
                                </button>
                                <form
                                    method="POST"
                                    action="{{ route('super_admin.academics.colleges.destroy', $college) }}"
                                    @submit.prevent="confirmDelete($event, 'College', @js($college->name))"
                                    class="inline"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                        aria-label="Delete college {{ $college->name }}"
                                        title="Delete college"
                                    >
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                        </svg>
                                    </button>
                                </form>
                            </div>
                        </div>

                        {{-- Level 2: Departments under College --}}
                        <div
                            x-show="isCollegeOpen({{ $college->id }})"
                            x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="border-t border-hairline-subtle bg-surface-50"
                        >
                            @if($college->departments->isEmpty())
                                <div class="px-4 py-4 text-xs text-ink-muted sm:px-5">
                                    No departments registered under {{ $college->code }} yet.
                                </div>
                            @else
                                <div class="divide-y divide-hairline-subtle">
                                    @foreach($college->departments as $department)
                                        @php
                                            $deptPayload = [
                                                'id' => $department->id,
                                                'college_id' => $department->college_id,
                                                'name' => $department->name,
                                                'code' => $department->code,
                                                'is_active' => (bool) $department->is_active,
                                            ];
                                        @endphp
                                        <div x-data="{ deptOpen: {{ $department->programs->isNotEmpty() ? 'true' : 'false' }} }">
                                            <div class="flex flex-col gap-2 px-4 py-3 transition-colors duration-150 hover:bg-surface-100/60 sm:flex-row sm:items-center sm:justify-between sm:pl-11 sm:pr-5">
                                                <button
                                                    type="button"
                                                    @click="deptOpen = !deptOpen"
                                                    :aria-expanded="deptOpen"
                                                    class="flex min-h-[44px] min-w-0 flex-1 items-start gap-2.5 text-left sm:items-center"
                                                >
                                                    <svg
                                                        class="mt-1 h-3.5 w-3.5 shrink-0 text-ink-muted transition-transform duration-150 sm:mt-0"
                                                        :class="deptOpen ? 'rotate-90 text-ink' : ''"
                                                        viewBox="0 0 24 24"
                                                        fill="none"
                                                        stroke="currentColor"
                                                        stroke-width="2"
                                                        aria-hidden="true"
                                                    >
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
                                                    </svg>
                                                    <div class="min-w-0 flex-1">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <span class="reo-code text-[11px]">{{ $department->code }}</span>
                                                            <span class="reo-status {{ $department->is_active ? 'reo-status-approved' : 'reo-status-neutral' }} text-[11px]">
                                                                {{ $department->is_active ? 'Active' : 'Inactive' }}
                                                            </span>
                                                        </div>
                                                        <div class="mt-0.5 text-sm font-semibold leading-snug text-ink break-words">{{ $department->name }}</div>
                                                        <span class="reo-tabular text-xs text-ink-muted">
                                                            {{ (int) $department->programs_count }} program(s)
                                                        </span>
                                                    </div>
                                                </button>

                                                <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        @click="openProgramCreate({{ $department->id }})"
                                                        class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                                    >
                                                        + Program
                                                    </button>
                                                    <button
                                                        type="button"
                                                        @click='openDepartmentEdit(@json($deptPayload))'
                                                        class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150"
                                                    >
                                                        Edit
                                                    </button>
                                                    <form
                                                        method="POST"
                                                        action="{{ route('super_admin.academics.departments.destroy', $department) }}"
                                                        @submit.prevent="confirmDelete($event, 'Department', @js($department->name))"
                                                        class="inline"
                                                    >
                                                        @csrf
                                                        @method('DELETE')
                                                        <button
                                                            type="submit"
                                                            class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                                            aria-label="Delete department {{ $department->name }}"
                                                            title="Delete department"
                                                        >
                                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                                            </svg>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>

                                            {{-- Level 3: Programs under Department --}}
                                            <div
                                                x-show="deptOpen"
                                                x-cloak
                                                x-transition:enter="transition ease-out duration-150"
                                                x-transition:enter-start="opacity-0 -translate-y-1"
                                                x-transition:enter-end="opacity-100 translate-y-0"
                                                x-transition:leave="transition ease-in duration-150"
                                                x-transition:leave-start="opacity-100 translate-y-0"
                                                x-transition:leave-end="opacity-0 -translate-y-1"
                                                class="border-t border-hairline-subtle bg-surface-card"
                                            >
                                                @if($department->programs->isEmpty())
                                                    <div class="py-3 pl-6 pr-4 text-xs text-ink-muted sm:pl-14 sm:pr-5">
                                                        No programs listed under {{ $department->code }}.
                                                    </div>
                                                @else
                                                    <ul class="divide-y divide-hairline-subtle">
                                                        @foreach($department->programs as $program)
                                                            @php
                                                                $programPayload = [
                                                                    'id' => $program->id,
                                                                    'department_id' => $program->department_id,
                                                                    'name' => $program->name,
                                                                    'code' => $program->code ?? '',
                                                                    'is_active' => (bool) $program->is_active,
                                                                ];
                                                            @endphp
                                                            <li class="flex flex-col gap-2 py-3 pl-6 pr-4 transition-colors duration-150 hover:bg-surface-50/80 sm:flex-row sm:items-center sm:justify-between sm:pl-16 sm:pr-5">
                                                                <div class="min-w-0 flex-1">
                                                                    <div class="flex flex-wrap items-center gap-2">
                                                                        @if($program->code)
                                                                            <span class="reo-code text-[11px]">{{ $program->code }}</span>
                                                                        @endif
                                                                        <span class="reo-status {{ $program->is_active ? 'reo-status-approved' : 'reo-status-neutral' }} text-[10px]">
                                                                            {{ $program->is_active ? 'Active' : 'Inactive' }}
                                                                        </span>
                                                                    </div>
                                                                    <div class="mt-0.5 text-sm leading-snug text-ink break-words">{{ $program->name }}</div>
                                                                </div>
                                                                <div class="flex shrink-0 items-center gap-1">
                                                                    <button
                                                                        type="button"
                                                                        @click='openProgramEdit(@json($programPayload))'
                                                                        class="reo-btn reo-btn-ghost reo-btn-sm transition-colors duration-150"
                                                                    >
                                                                        Edit
                                                                    </button>
                                                                    <form
                                                                        method="POST"
                                                                        action="{{ route('super_admin.academics.programs.destroy', $program) }}"
                                                                        @submit.prevent="confirmDelete($event, 'Program', @js($program->name))"
                                                                        class="inline"
                                                                    >
                                                                        @csrf
                                                                        @method('DELETE')
                                                                        <button
                                                                            type="submit"
                                                                            class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                                                            aria-label="Delete program {{ $program->name }}"
                                                                            title="Delete program"
                                                                        >
                                                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                                                            </svg>
                                                                        </button>
                                                                    </form>
                                                                </div>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </section>
                @endforeach
            </div>
        @endif

        {{-- Unified Slide-Over Drawer for College / Department / Program --}}
        <div
            x-show="drawerType !== null"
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
            aria-labelledby="academic-drawer-title"
            @keydown.escape.window="if (drawerType !== null) closeDrawer()"
        >
            <div
                x-show="drawerType !== null"
                x-transition:enter="transition-opacity ease-out duration-180"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="closeDrawer()"
                class="reo-scrim"
            ></div>

            <div
                x-show="drawerType !== null"
                x-transition:enter="transform transition ease-out duration-200"
                x-transition:enter-start="translate-x-full"
                x-transition:enter-end="translate-x-0"
                x-transition:leave="transform transition ease-in duration-150"
                x-transition:leave-start="translate-x-0"
                x-transition:leave-end="translate-x-full"
                class="reo-drawer w-full max-w-full sm:max-w-lg"
            >
                <div class="flex shrink-0 items-center justify-between border-b border-hairline bg-surface-card px-5 py-4">
                    <h2 id="academic-drawer-title" class="text-base font-bold text-ink" x-text="drawerTitle"></h2>
                    <button type="button" @click="closeDrawer()" class="reo-btn-icon transition-colors duration-150" aria-label="Close drawer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- College Form --}}
                <template x-if="drawerType === 'college'">
                    <form method="POST" :action="collegeAction" class="flex min-h-0 flex-1 flex-col">
                        @csrf
                        <template x-if="drawerMode === 'edit'">
                            <input type="hidden" name="_method" value="PATCH">
                        </template>
                        <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                            <div>
                                <label for="acad-college-name" class="reo-label">College Name</label>
                                <input id="acad-college-name" type="text" name="name" x-model="collegeForm.name" required maxlength="255" placeholder="College of Computing Studies" class="reo-input">
                            </div>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="acad-college-code" class="reo-label">Short Code</label>
                                    <input id="acad-college-code" type="text" name="code" x-model="collegeForm.code" required maxlength="20" placeholder="CCS" class="reo-input uppercase">
                                </div>
                                <div>
                                    <label for="acad-college-color" class="reo-label">Chart Color (#RRGGBB)</label>
                                    <div class="flex items-center gap-2">
                                        <input type="color" x-model="collegeForm.color_assign" aria-label="Pick college color" class="h-[44px] w-12 shrink-0 cursor-pointer rounded border border-hairline bg-surface-card p-1">
                                        <input id="acad-college-color" type="text" name="color_assign" x-model="collegeForm.color_assign" pattern="^#[0-9A-Fa-f]{6}$" maxlength="7" class="reo-input font-mono text-xs">
                                    </div>
                                </div>
                            </div>
                            <div>
                                <input type="hidden" name="is_active" value="0">
                                <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                    <input type="checkbox" name="is_active" value="1" x-model="collegeForm.is_active" class="h-4 w-4 accent-crimson">
                                    <span>Active College</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                            <button type="button" @click="closeDrawer()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                            <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="drawerMode === 'edit' ? 'Save College' : 'Create College'"></button>
                        </div>
                    </form>
                </template>

                {{-- Department Form --}}
                <template x-if="drawerType === 'department'">
                    <form method="POST" :action="deptAction" class="flex min-h-0 flex-1 flex-col">
                        @csrf
                        <template x-if="drawerMode === 'edit'">
                            <input type="hidden" name="_method" value="PATCH">
                        </template>
                        <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                            <div>
                                <label for="acad-dept-college" class="reo-label">Parent College</label>
                                <select id="acad-dept-college" name="college_id" x-model="deptForm.college_id" required class="reo-select">
                                    <option value="">Select college...</option>
                                    @foreach($colleges as $col)
                                        <option value="{{ $col->id }}">{{ $col->code }} ({{ $col->name }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="acad-dept-name" class="reo-label">Department Name</label>
                                <input id="acad-dept-name" type="text" name="name" x-model="deptForm.name" required maxlength="255" placeholder="Department of Computer Science" class="reo-input">
                            </div>
                            <div>
                                <label for="acad-dept-code" class="reo-label">Department Code</label>
                                <input id="acad-dept-code" type="text" name="code" x-model="deptForm.code" required maxlength="20" placeholder="DCS" class="reo-input uppercase">
                            </div>
                            <div>
                                <input type="hidden" name="is_active" value="0">
                                <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                    <input type="checkbox" name="is_active" value="1" x-model="deptForm.is_active" class="h-4 w-4 accent-crimson">
                                    <span>Active Department</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                            <button type="button" @click="closeDrawer()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                            <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="drawerMode === 'edit' ? 'Save Department' : 'Create Department'"></button>
                        </div>
                    </form>
                </template>

                {{-- Program Form --}}
                <template x-if="drawerType === 'program'">
                    <form method="POST" :action="programAction" class="flex min-h-0 flex-1 flex-col">
                        @csrf
                        <template x-if="drawerMode === 'edit'">
                            <input type="hidden" name="_method" value="PATCH">
                        </template>
                        <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                            <div>
                                <label for="acad-prog-dept" class="reo-label">Parent Department</label>
                                <select id="acad-prog-dept" name="department_id" x-model="programForm.department_id" required class="reo-select">
                                    <option value="">Select department...</option>
                                    @foreach($departments as $dept)
                                        <option value="{{ $dept->id }}">{{ $dept->college?->code ?? 'WMSU' }} / {{ $dept->name }} ({{ $dept->code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="acad-prog-name" class="reo-label">Program Name</label>
                                <input id="acad-prog-name" type="text" name="name" x-model="programForm.name" required maxlength="255" placeholder="BS in Computer Science" class="reo-input">
                            </div>
                            <div>
                                <label for="acad-prog-code" class="reo-label">Program Code (Optional)</label>
                                <input id="acad-prog-code" type="text" name="code" x-model="programForm.code" maxlength="24" placeholder="BSCS" class="reo-input uppercase">
                            </div>
                            <div>
                                <input type="hidden" name="is_active" value="0">
                                <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                    <input type="checkbox" name="is_active" value="1" x-model="programForm.is_active" class="h-4 w-4 accent-crimson">
                                    <span>Active Academic Program</span>
                                </label>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                            <button type="button" @click="closeDrawer()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                            <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="drawerMode === 'edit' ? 'Save Program' : 'Create Program'"></button>
                        </div>
                    </form>
                </template>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoAcademicsManager', (cfg) => ({
                openColleges: Array.isArray(cfg.initialCollegeIds) ? cfg.initialCollegeIds.map(Number) : [],
                drawerType: null, // 'college' | 'department' | 'program' | null
                drawerMode: 'create',
                collegeForm: { id: null, name: '', code: '', color_assign: '#8B0000', is_active: true },
                deptForm: { id: null, college_id: '', name: '', code: '', is_active: true },
                programForm: { id: null, department_id: '', name: '', code: '', is_active: true },

                get drawerTitle() {
                    const verb = this.drawerMode === 'edit' ? 'Edit' : 'Add';
                    if (this.drawerType === 'college') return `${verb} College`;
                    if (this.drawerType === 'department') return `${verb} Department`;
                    if (this.drawerType === 'program') return `${verb} Academic Program`;
                    return '';
                },

                get collegeAction() {
                    return this.drawerMode === 'edit' && this.collegeForm.id
                        ? cfg.collegeUpdateUrl.replace('__ID__', encodeURIComponent(this.collegeForm.id))
                        : cfg.collegeStoreUrl;
                },

                get deptAction() {
                    return this.drawerMode === 'edit' && this.deptForm.id
                        ? cfg.deptUpdateUrl.replace('__ID__', encodeURIComponent(this.deptForm.id))
                        : cfg.deptStoreUrl;
                },

                get programAction() {
                    return this.drawerMode === 'edit' && this.programForm.id
                        ? cfg.programUpdateUrl.replace('__ID__', encodeURIComponent(this.programForm.id))
                        : cfg.programStoreUrl;
                },

                isCollegeOpen(id) {
                    return this.openColleges.includes(Number(id));
                },

                toggleCollege(id) {
                    const num = Number(id);
                    if (this.openColleges.includes(num)) {
                        this.openColleges = this.openColleges.filter((x) => x !== num);
                    } else {
                        this.openColleges = [...this.openColleges, num];
                    }
                },

                expandAll(ids) {
                    this.openColleges = (ids || []).map(Number);
                },

                collapseAll() {
                    this.openColleges = [];
                },

                handleHeaderAdd(type) {
                    if (type === 'college') this.openCollegeCreate();
                    else if (type === 'department') this.openDepartmentCreate();
                    else if (type === 'program') this.openProgramCreate();
                },

                openCollegeCreate() {
                    this.drawerType = 'college';
                    this.drawerMode = 'create';
                    this.collegeForm = { id: null, name: '', code: '', color_assign: '#8B0000', is_active: true };
                },

                openCollegeEdit(payload) {
                    this.drawerType = 'college';
                    this.drawerMode = 'edit';
                    this.collegeForm = Object.assign({ id: null, name: '', code: '', color_assign: '#8B0000', is_active: true }, payload || {});
                },

                openDepartmentCreate(collegeId = '') {
                    this.drawerType = 'department';
                    this.drawerMode = 'create';
                    this.deptForm = { id: null, college_id: collegeId ? String(collegeId) : '', name: '', code: '', is_active: true };
                },

                openDepartmentEdit(payload) {
                    this.drawerType = 'department';
                    this.drawerMode = 'edit';
                    this.deptForm = Object.assign({ id: null, college_id: '', name: '', code: '', is_active: true }, payload || {}, {
                        college_id: payload?.college_id ? String(payload.college_id) : '',
                    });
                },

                openProgramCreate(departmentId = '') {
                    this.drawerType = 'program';
                    this.drawerMode = 'create';
                    this.programForm = { id: null, department_id: departmentId ? String(departmentId) : '', name: '', code: '', is_active: true };
                },

                openProgramEdit(payload) {
                    this.drawerType = 'program';
                    this.drawerMode = 'edit';
                    this.programForm = Object.assign({ id: null, department_id: '', name: '', code: '', is_active: true }, payload || {}, {
                        department_id: payload?.department_id ? String(payload.department_id) : '',
                    });
                },

                closeDrawer() {
                    this.drawerType = null;
                },

                async confirmDelete(event, entityLabel, name) {
                    const ok = await window.reoConfirm({
                        title: `Delete ${entityLabel}`,
                        message: `Delete ${entityLabel.toLowerCase()} "${name}"? Child records linked to it may also be affected.`,
                        confirmText: `Delete ${entityLabel}`,
                        cancelText: 'Cancel',
                        variant: 'danger',
                    });
                    if (ok) {
                        event.target.submit();
                    }
                },
            }));
        });
    </script>
</x-layouts.app>
