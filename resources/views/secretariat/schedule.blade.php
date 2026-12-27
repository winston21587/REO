@php
    $schedulePageConfig = [
        'storeUrl' => route('secretariat.schedule.store'),
        'updateUrlTemplate' => route('secretariat.schedule.update', ['schedule' => '__ID__']),
        'openOnError' => $errors->any(),
        'activityTypes' => $activityTypes,
    ];

    $scheduleTypeMeta = static function (?string $type): array {
        return match ($type) {
            'submission' => [
                'label' => 'Submission',
                'badgeClass' => 'bg-[#eaf2ff] text-[#1e40af]',
            ],
            'revision' => [
                'label' => 'Revision',
                'badgeClass' => 'bg-[#fef3dc] text-[#92400e]',
            ],
            'claiming' => [
                'label' => 'Claiming',
                'badgeClass' => 'bg-[#e8f7ef] text-[#065f46]',
            ],
            default => [
                'label' => 'General',
                'badgeClass' => 'bg-surface-muted text-ink-secondary',
            ],
        };
    };
@endphp

<x-layouts.app
    title="Weekly Office Schedule"
    subtitle="Manage published REO submission, revision, and clearance claiming windows shown on the public portal."
>
    <x-slot:actions>
        <button
            type="button"
            onclick="window.dispatchEvent(new CustomEvent('reo:open-schedule-drawer'))"
            class="reo-btn reo-btn-primary min-h-[44px] px-3 sm:px-4"
            aria-label="Add Schedule Window"
            title="Add Schedule Window"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span class="hidden sm:inline">Add Schedule Window</span>
        </button>
    </x-slot:actions>

    <div
        x-data="reoOfficeScheduleManager(@js($schedulePageConfig))"
        @reo:open-schedule-drawer.window="openCreate()"
        @keydown.escape.window="if (drawerOpen) closeDrawer()"
        class="space-y-6"
    >
        @if($errors->any())
            <div role="alert" class="reo-callout reo-callout-rose space-y-1">
                <p class="text-sm font-bold text-status-action">Please review the following schedule validation issues:</p>
                <ul class="list-disc pl-5 text-sm text-ink-secondary space-y-0.5 break-words">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Summary KPI Strip --}}
        <div class="reo-kpi-strip grid-cols-2 gap-px bg-hairline-subtle lg:grid-cols-4">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Active Windows</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-approved">
                    {{ number_format((int) ($stats['active'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Published on public portal</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Application Intake</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-assigned">
                    {{ number_format((int) ($stats['submission'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">New protocol submission windows</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Revision Windows</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-triage">
                    {{ number_format((int) ($stats['revision'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Revised protocol follow-up days</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Hidden Drafts</div>
                <div class="reo-kpi-value mt-1 text-2xl text-ink-secondary">
                    {{ number_format((int) ($stats['inactive'] ?? 0)) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Saved but not visible publicly</p>
            </div>
        </div>

        {{-- Live Public Portal Homepage Preview Strip --}}
        <section class="reo-card overflow-hidden">
            <div class="reo-card-header bg-surface-50">
                <div class="min-w-0">
                    <h2 class="font-heading text-sm font-bold text-ink">Live Homepage Schedule Preview</h2>
                    <p class="text-xs text-ink-muted">
                        Exact schedule strip visible to researchers on the WMSU REO public portal. Changes invalidate cache immediately.
                    </p>
                </div>
                <span class="reo-status reo-status-approved shrink-0">Public Strip</span>
            </div>

            <div class="p-4 sm:p-5">
                @if ($activeSchedules->isEmpty())
                    <div class="reo-panel-muted text-sm text-ink-muted text-center py-6">
                        No active weekly schedule entries are published right now. Enable or add a schedule window below.
                    </div>
                @else
                    <div class="grid grid-cols-1 gap-3.5 md:grid-cols-3">
                        @foreach ($activeSchedules as $preview)
                            @php
                                $previewType = $scheduleTypeMeta($preview->activity_type);
                                $surfaceTone = match ($preview->activity_type) {
                                    'submission' => 'bg-crimson-50/60',
                                    'revision' => 'bg-[#fef8ec]',
                                    'claiming' => 'bg-[#edf7f2]',
                                    default => 'bg-surface-muted',
                                };
                            @endphp
                            <article class="rounded-xl p-4 space-y-2 min-w-0 {{ $surfaceTone }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center rounded-md px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap {{ $previewType['badgeClass'] }}" title="{{ $preview->typeLabel() }}">
                                        {{ $previewType['label'] }}
                                    </span>
                                    <span class="text-xs font-semibold text-ink-secondary reo-tabular whitespace-nowrap">
                                        {{ $preview->time_window }}
                                    </span>
                                </div>
                                <div class="space-y-1 min-w-0">
                                    <h3 class="font-heading text-base font-bold text-ink leading-snug break-words">
                                        {{ $preview->day_range }}
                                    </h3>
                                    <p class="text-sm font-semibold text-crimson break-words">
                                        {{ $preview->activity_title }}
                                    </p>
                                    @if ($preview->notes)
                                        <p class="text-xs text-ink-secondary leading-relaxed break-words">
                                            {{ $preview->notes }}
                                        </p>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        {{-- Weekly Office Schedule Management Ledger --}}
        <section class="reo-ledger-wrap">
            <div class="reo-card-header bg-surface-50">
                <div class="min-w-0">
                    <h2 class="font-heading text-sm font-bold text-ink">Configured Weekly Schedule Windows</h2>
                    <p class="text-xs text-ink-muted reo-tabular">
                        {{ $schedules->count() }} schedule entry(ies) ordered by display priority
                    </p>
                </div>
                <button
                    type="button"
                    @click="openCreate()"
                    class="reo-btn reo-btn-secondary reo-btn-sm shrink-0"
                >
                    + Add Window
                </button>
            </div>

            @if ($schedules->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No office schedule windows configured"
                        description="Add your weekly intake, revision, and clearance claiming schedule so researchers know when to visit or submit."
                    >
                        <button type="button" @click="openCreate()" class="reo-btn reo-btn-primary reo-btn-sm">
                            Add First Schedule Window
                        </button>
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Clean 6-Column Non-Scrollable table-fixed Desktop Ledger (>= lg) --}}
                <div class="hidden lg:block w-full overflow-hidden">
                    <table class="reo-ledger-table table-fixed w-full">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th !pl-5 !pr-2.5 xl:!pr-3 w-[17%]">Day Range</th>
                                <th scope="col" class="reo-ledger-th !px-2.5 xl:!px-3 w-[26%]">Activity &amp; Notes</th>
                                <th scope="col" class="reo-ledger-th !px-2.5 w-[14%]">Type</th>
                                <th scope="col" class="reo-ledger-th !px-2.5 xl:!px-3 w-[18%]">Time Window</th>
                                <th scope="col" class="reo-ledger-th !px-2 xl:!px-3 w-[9%]">Status</th>
                                <th scope="col" class="reo-ledger-th !pl-2 xl:!pl-3 !pr-5 w-[16%] text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($schedules as $item)
                                @php
                                    $itemType = $scheduleTypeMeta($item->activity_type);
                                    $itemPayload = [
                                        'id' => $item->id,
                                        'day_range' => $item->day_range,
                                        'activity_title' => $item->activity_title,
                                        'activity_type' => $item->activity_type,
                                        'time_window' => $item->time_window,
                                        'notes' => $item->notes ?? '',
                                        'sort_order' => (int) $item->sort_order,
                                        'is_active' => (bool) $item->is_active,
                                    ];
                                @endphp
                                <tr class="reo-ledger-row">
                                    <td class="reo-ledger-td !pl-5 !pr-2.5 xl:!pr-3 min-w-0">
                                        <div class="flex items-baseline gap-1.5 min-w-0">
                                            <span class="font-mono text-xs font-semibold text-ink-muted reo-tabular shrink-0" title="Display priority #{{ $item->sort_order }}">
                                                #{{ $item->sort_order }}
                                            </span>
                                            <span class="font-semibold text-ink break-words leading-snug">
                                                {{ $item->day_range }}
                                            </span>
                                        </div>
                                    </td>

                                    <td class="reo-ledger-td !px-2.5 xl:!px-3 min-w-0">
                                        <div class="text-sm font-semibold text-ink truncate" title="{{ $item->activity_title }}">
                                            {{ $item->activity_title }}
                                        </div>
                                        @if ($item->notes)
                                            <div class="mt-0.5 text-xs text-ink-muted truncate" title="{{ $item->notes }}">
                                                {{ $item->notes }}
                                            </div>
                                        @endif
                                    </td>

                                    <td class="reo-ledger-td !px-2.5">
                                        <span class="inline-flex items-center rounded-md px-2 xl:px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap {{ $itemType['badgeClass'] }}" title="{{ $item->typeLabel() }}">
                                            {{ $itemType['label'] }}
                                        </span>
                                    </td>

                                    <td class="reo-ledger-td !px-2.5 xl:!px-3">
                                        <span class="text-xs font-semibold text-ink-secondary reo-tabular whitespace-nowrap" title="{{ $item->time_window }}">
                                            {{ $item->time_window }}
                                        </span>
                                    </td>

                                    <td class="reo-ledger-td !px-2 xl:!px-3">
                                        <span class="reo-status {{ $item->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                            {{ $item->is_active ? 'Active' : 'Hidden' }}
                                        </span>
                                    </td>

                                    <td class="reo-ledger-td !pl-2 xl:!pl-3 !pr-5 text-right">
                                        <div class="inline-flex items-center justify-end gap-1 xl:gap-1.5">
                                            <button
                                                type="button"
                                                @click='openEdit(@json($itemPayload))'
                                                class="reo-btn reo-btn-secondary reo-btn-sm !px-2.5 xl:!px-3"
                                            >
                                                Edit
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('secretariat.schedule.destroy', $item) }}"
                                                @submit.prevent="confirmDelete($event, @js($item->activity_title), @js($item->day_range))"
                                                class="inline-flex shrink-0"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="reo-btn-icon !min-w-[36px] !min-h-[36px] xl:!min-w-[40px] xl:!min-h-[40px] text-ink-muted hover:text-status-action"
                                                    aria-label="Delete {{ $item->activity_title }}"
                                                    title="Delete schedule window"
                                                >
                                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                                    </svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Responsive Schedule Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach ($schedules as $item)
                        @php
                            $itemType = $scheduleTypeMeta($item->activity_type);
                            $itemPayload = [
                                'id' => $item->id,
                                'day_range' => $item->day_range,
                                'activity_title' => $item->activity_title,
                                'activity_type' => $item->activity_type,
                                'time_window' => $item->time_window,
                                'notes' => $item->notes ?? '',
                                'sort_order' => (int) $item->sort_order,
                                'is_active' => (bool) $item->is_active,
                            ];
                        @endphp
                        <div class="reo-ledger-mobile-card min-w-0 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-semibold text-ink-muted reo-tabular">#{{ $item->sort_order }}</span>
                                    <span class="inline-flex items-center rounded-md px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap {{ $itemType['badgeClass'] }}" title="{{ $item->typeLabel() }}">
                                        {{ $itemType['label'] }}
                                    </span>
                                </div>
                                <span class="reo-status {{ $item->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                    {{ $item->is_active ? 'Active' : 'Hidden' }}
                                </span>
                            </div>

                            <div class="min-w-0 space-y-1">
                                <div class="font-heading text-base font-bold text-ink break-words">{{ $item->day_range }}</div>
                                <div class="text-sm font-semibold text-crimson break-words">{{ $item->activity_title }}</div>
                                <div class="text-xs font-semibold text-ink-secondary reo-tabular">{{ $item->time_window }}</div>
                                @if ($item->notes)
                                    <p class="text-xs text-ink-secondary leading-relaxed break-words pt-0.5">{{ $item->notes }}</p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-2 pt-2.5 border-t border-hairline-subtle">
                                <button type="button" @click='openEdit(@json($itemPayload))' class="reo-btn reo-btn-secondary reo-btn-sm">
                                    Edit
                                </button>
                                <form
                                    method="POST"
                                    action="{{ route('secretariat.schedule.destroy', $item) }}"
                                    @submit.prevent="confirmDelete($event, @js($item->activity_title), @js($item->day_range))"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm text-status-action">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Smooth Add / Edit Schedule Slide-Over Drawer (z-50 isolate) --}}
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
                aria-labelledby="schedule-drawer-title"
            >
                <div
                    x-show="drawerOpen"
                    x-transition:enter="transition-opacity ease-out duration-180"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition-opacity ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    @click="closeDrawer()"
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
                    class="reo-drawer w-full max-w-full sm:max-w-lg"
                >
                    <div class="px-5 py-4 border-b border-hairline bg-surface-card flex items-center justify-between gap-3 shrink-0">
                        <div class="min-w-0">
                            <h2 id="schedule-drawer-title" class="font-heading text-base font-bold text-ink" x-text="mode === 'edit' ? 'Edit Schedule Window' : 'Add Schedule Window'"></h2>
                            <p class="text-xs text-ink-muted mt-0.5">Saved entries update the public WMSU REO homepage schedule immediately.</p>
                        </div>
                        <button type="button" @click="closeDrawer()" class="reo-btn-icon shrink-0" aria-label="Close schedule drawer">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>

                    <form method="POST" :action="formAction" class="flex-1 flex flex-col min-h-0">
                        @csrf
                        <template x-if="mode === 'edit'">
                            <input type="hidden" name="_method" value="PATCH">
                        </template>

                        <div class="flex-1 overflow-y-auto overscroll-contain px-5 py-4 pb-8 space-y-4">
                            {{-- Live Mini Preview inside Drawer --}}
                            <div class="reo-panel-muted space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="reo-kpi-label">Live Card Preview</span>
                                    <span class="font-mono text-xs font-semibold text-ink-secondary reo-tabular" x-text="form.time_window || '8:00 AM – 5:00 PM'"></span>
                                </div>
                                <div class="font-heading text-sm font-bold text-ink break-words" x-text="form.day_range || 'Monday – Wednesday'"></div>
                                <div class="text-xs font-semibold text-crimson break-words" x-text="form.activity_title || 'Application Submission'"></div>
                                <p class="text-xs text-ink-secondary break-words" x-show="form.notes" x-text="form.notes"></p>
                            </div>

                            <div>
                                <label for="sched-day-range" class="reo-label">Day Range</label>
                                <input
                                    id="sched-day-range"
                                    type="text"
                                    name="day_range"
                                    x-model="form.day_range"
                                    required
                                    maxlength="120"
                                    placeholder="e.g. Monday – Wednesday"
                                    class="reo-input"
                                >
                            </div>

                            <div>
                                <label for="sched-activity-title" class="reo-label">Activity Title</label>
                                <input
                                    id="sched-activity-title"
                                    type="text"
                                    name="activity_title"
                                    x-model="form.activity_title"
                                    required
                                    maxlength="160"
                                    placeholder="e.g. Application Submission"
                                    class="reo-input"
                                >
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label for="sched-activity-type" class="reo-label">Activity Category</label>
                                    <select id="sched-activity-type" name="activity_type" x-model="form.activity_type" required class="reo-select">
                                        @foreach ($activityTypes as $typeValue => $typeLabel)
                                            <option value="{{ $typeValue }}">{{ $typeLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div>
                                    <label for="sched-time-window" class="reo-label">Time Window</label>
                                    <input
                                        id="sched-time-window"
                                        type="text"
                                        name="time_window"
                                        x-model="form.time_window"
                                        required
                                        maxlength="120"
                                        placeholder="e.g. 8:00 AM – 5:00 PM"
                                        class="reo-input reo-tabular"
                                    >
                                </div>
                            </div>

                            <div>
                                <label for="sched-notes" class="reo-label">Scope / Office Instructions (Optional)</label>
                                <textarea
                                    id="sched-notes"
                                    name="notes"
                                    x-model="form.notes"
                                    rows="3"
                                    maxlength="1000"
                                    placeholder="Describe what researchers may submit or claim during this window..."
                                    class="reo-textarea"
                                ></textarea>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 items-end">
                                <div>
                                    <label for="sched-sort-order" class="reo-label">Display Order</label>
                                    <input
                                        id="sched-sort-order"
                                        type="number"
                                        name="sort_order"
                                        x-model="form.sort_order"
                                        min="0"
                                        max="65535"
                                        class="reo-input reo-tabular"
                                    >
                                </div>

                                <div>
                                    <input type="hidden" name="is_active" value="0">
                                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                        <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="h-4 w-4 accent-crimson">
                                        <span>Published on homepage</span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div class="px-5 py-3.5 border-t border-hairline bg-surface-50 flex items-center justify-end gap-2 shrink-0">
                            <button type="button" @click="closeDrawer()" class="reo-btn reo-btn-secondary">Cancel</button>
                            <button type="submit" class="reo-btn reo-btn-primary" x-text="mode === 'edit' ? 'Save Schedule' : 'Add Window'"></button>
                        </div>
                    </form>
                </aside>
            </div>
        </template>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoOfficeScheduleManager', (cfg) => ({
                storeUrl: cfg.storeUrl,
                updateUrlTemplate: cfg.updateUrlTemplate,
                drawerOpen: Boolean(cfg.openOnError),
                mode: 'create',
                form: {
                    id: null,
                    day_range: @json(old('day_range', '')),
                    activity_title: @json(old('activity_title', '')),
                    activity_type: @json(old('activity_type', 'submission')),
                    time_window: @json(old('time_window', '8:00 AM – 5:00 PM')),
                    notes: @json(old('notes', '')),
                    sort_order: @json(old('sort_order', '')),
                    is_active: true,
                },

                get formAction() {
                    return this.mode === 'edit' && this.form.id
                        ? this.updateUrlTemplate.replace('__ID__', encodeURIComponent(this.form.id))
                        : this.storeUrl;
                },

                openCreate() {
                    this.mode = 'create';
                    this.form = {
                        id: null,
                        day_range: '',
                        activity_title: '',
                        activity_type: 'submission',
                        time_window: '8:00 AM – 5:00 PM',
                        notes: '',
                        sort_order: '',
                        is_active: true,
                    };
                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                openEdit(payload) {
                    this.mode = 'edit';
                    this.form = Object.assign({
                        id: null,
                        day_range: '',
                        activity_title: '',
                        activity_type: 'submission',
                        time_window: '8:00 AM – 5:00 PM',
                        notes: '',
                        sort_order: 0,
                        is_active: true,
                    }, payload || {});
                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                closeDrawer() {
                    this.drawerOpen = false;
                    document.documentElement.classList.remove('overflow-hidden');
                },

                async confirmDelete(event, title, dayRange) {
                    const ok = await window.reoConfirm({
                        title: 'Remove Schedule Window',
                        message: `Delete "${title}" (${dayRange}) from the weekly office schedule?`,
                        confirmText: 'Remove Window',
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
