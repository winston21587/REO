@php
    $feesPageConfig = [
        'storeUrl' => route('super_admin.fees.store'),
        'updateUrlTemplate' => route('super_admin.fees.update', ['category' => '__ID__']),
        'defaultClassification' => $classifications[0] ?? 'Course Requirement',
        'openOnError' => $errors->any(),
    ];
@endphp

<x-layouts.app
    title="Review Fee Schedule"
    subtitle="Configure ethics review fee categories and monitor verified Official Receipt collections."
>
    <x-slot:actions>
        <button
            type="button"
            onclick="window.dispatchEvent(new CustomEvent('reo:open-fee-drawer'))"
            class="reo-btn reo-btn-primary min-h-[44px] px-2.5 transition-colors duration-150 sm:px-4"
            aria-label="Add Fee Category"
            title="Add Fee Category"
        >
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span class="hidden sm:inline">Add Fee Category</span>
        </button>
    </x-slot:actions>

    <div
        x-data="reoFeesManager(@js($feesPageConfig))"
        @reo:open-fee-drawer.window="openCreate()"
        class="space-y-6"
    >
        @if($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50/80 p-4">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-status-action" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-status-action">Please fix the following validation issues:</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-ink-secondary break-words">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        {{-- Revenue & Catalog KPI Strip --}}
        <div class="reo-kpi-strip grid-cols-2 gap-px bg-hairline-subtle lg:grid-cols-4">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Verified OR Revenue</div>
                <div class="reo-kpi-value mt-1 text-lg text-status-approved break-words sm:text-2xl">
                    PHP {{ number_format((float) $verifiedRevenue, 2) }}
                </div>
                <p class="reo-tabular mt-1 text-xs text-ink-muted">{{ number_format((int) $verifiedOrCount) }} verified receipt(s)</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Pending OR Collections</div>
                <div class="reo-kpi-value mt-1 text-lg text-status-triage break-words sm:text-2xl">
                    PHP {{ number_format((float) $pendingRevenue, 2) }}
                </div>
                <p class="mt-1 text-xs text-ink-muted">Awaiting Secretariat OR verification</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Active Categories</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) $activeCategories) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Selectable on new protocol submissions</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Fee Entries</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) $totalCategories) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Grouped across {{ count($classifications) }} classifications</p>
            </div>
        </div>

        {{-- Grouped Category Fee Ledgers --}}
        <div class="space-y-5">
            @foreach($classifications as $classification)
                @php
                    $items = $groupedCategories->get($classification, collect());
                @endphp
                <section class="reo-ledger-wrap">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-hairline bg-surface-50 px-4 py-3 sm:px-5">
                        <div class="min-w-0">
                            <h2 class="text-sm font-bold text-ink break-words">{{ $classification }}</h2>
                            <p class="reo-tabular text-xs text-ink-muted">{{ $items->count() }} category entry(ies)</p>
                        </div>
                        <button
                            type="button"
                            @click='openCreate(@json($classification))'
                            class="reo-btn reo-btn-secondary reo-btn-sm max-w-full whitespace-normal text-left transition-colors duration-150 sm:whitespace-nowrap"
                        >
                            + Add Category
                        </button>
                    </div>

                    @if($items->isEmpty())
                        <div class="p-6 text-center text-sm text-ink-muted">
                            No fee categories configured under {{ $classification }} yet.
                        </div>
                    @else
                        {{-- Desktop Dense Table --}}
                        <div class="reo-ledger-scroll hidden lg:block">
                            <table class="reo-ledger-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="reo-ledger-th w-20">Order</th>
                                        <th scope="col" class="reo-ledger-th">Category Name</th>
                                        <th scope="col" class="reo-ledger-th text-right">Review Fee</th>
                                        <th scope="col" class="reo-ledger-th text-right">Protocols</th>
                                        <th scope="col" class="reo-ledger-th">Status</th>
                                        <th scope="col" class="reo-ledger-th text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($items as $category)
                                        @php
                                            $catPayload = [
                                                'id' => $category->id,
                                                'classification' => $category->classification,
                                                'name' => $category->name,
                                                'fee' => number_format((float) $category->fee, 2, '.', ''),
                                                'sort_order' => (int) $category->sort_order,
                                                'is_active' => (bool) $category->is_active,
                                            ];
                                        @endphp
                                        <tr class="reo-ledger-row transition-colors duration-150">
                                            <td class="reo-ledger-td reo-tabular font-semibold text-ink-muted">
                                                #{{ $category->sort_order }}
                                            </td>
                                            <td class="reo-ledger-td font-semibold text-ink">
                                                {{ $category->name }}
                                            </td>
                                            <td class="reo-ledger-td whitespace-nowrap text-right font-semibold text-ink reo-tabular">
                                                PHP {{ number_format((float) $category->fee, 2) }}
                                            </td>
                                            <td class="reo-ledger-td whitespace-nowrap text-right text-ink-secondary reo-tabular">
                                                {{ number_format((int) $category->protocols_count) }}
                                            </td>
                                            <td class="reo-ledger-td whitespace-nowrap">
                                                <span class="reo-status {{ $category->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                                    {{ $category->is_active ? 'Active' : 'Inactive' }}
                                                </span>
                                            </td>
                                            <td class="reo-ledger-td whitespace-nowrap text-right">
                                                <div class="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        @click='openEdit(@json($catPayload))'
                                                        class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150"
                                                    >
                                                        Edit
                                                    </button>
                                                    <form
                                                        method="POST"
                                                        action="{{ route('super_admin.fees.destroy', $category) }}"
                                                        @submit.prevent="confirmDelete($event, @js($category->name), {{ (int) $category->protocols_count }})"
                                                        class="inline"
                                                    >
                                                        @csrf
                                                        @method('DELETE')
                                                        <button
                                                            type="submit"
                                                            class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                                            aria-label="Delete {{ $category->name }}"
                                                            title="Delete category"
                                                        >
                                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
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

                        {{-- Mobile Cards (< lg) --}}
                        <div class="divide-y divide-hairline-subtle lg:hidden">
                            @foreach($items as $category)
                                @php
                                    $catPayload = [
                                        'id' => $category->id,
                                        'classification' => $category->classification,
                                        'name' => $category->name,
                                        'fee' => number_format((float) $category->fee, 2, '.', ''),
                                        'sort_order' => (int) $category->sort_order,
                                        'is_active' => (bool) $category->is_active,
                                    ];
                                @endphp
                                <div class="reo-ledger-mobile-card space-y-2.5 transition-colors duration-150">
                                    <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                        <span class="reo-status {{ $category->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                            {{ $category->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                        <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                        <span class="reo-tabular text-xs font-semibold text-ink-muted">Order #{{ $category->sort_order }}</span>
                                        <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                        <span class="reo-tabular text-xs text-ink-muted">{{ number_format((int) $category->protocols_count) }} protocol(s)</span>
                                    </div>

                                    <div class="min-w-0">
                                        <div class="font-semibold leading-snug text-ink break-words">{{ $category->name }}</div>
                                        <div class="reo-tabular mt-1 text-base font-bold text-crimson">
                                            PHP {{ number_format((float) $category->fee, 2) }}
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-hairline-subtle pt-2.5">
                                        <button type="button" @click='openEdit(@json($catPayload))' class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">Edit</button>
                                        <form
                                            method="POST"
                                            action="{{ route('super_admin.fees.destroy', $category) }}"
                                            @submit.prevent="confirmDelete($event, @js($category->name), {{ (int) $category->protocols_count }})"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="reo-btn reo-btn-ghost reo-btn-sm text-status-action transition-colors duration-150">Delete</button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endforeach
        </div>

        {{-- Add / Edit Fee Category Drawer --}}
        <div
            x-show="drawerOpen"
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
            aria-labelledby="fee-drawer-title"
            @keydown.escape.window="if (drawerOpen) close()"
        >
            <div
                x-show="drawerOpen"
                x-transition:enter="transition-opacity ease-out duration-180"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="close()"
                class="reo-scrim"
            ></div>

            <div
                x-show="drawerOpen"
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
                        <h2 id="fee-drawer-title" class="text-base font-bold text-ink" x-text="mode === 'edit' ? 'Edit Fee Category' : 'Add Fee Category'"></h2>
                        <p class="mt-0.5 text-xs text-ink-muted">Fee updates apply to future protocol submissions only; existing protocol snapshots remain locked.</p>
                    </div>
                    <button type="button" @click="close()" class="reo-btn-icon shrink-0 transition-colors duration-150" aria-label="Close drawer">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form method="POST" :action="formAction" class="flex min-h-0 flex-1 flex-col">
                    @csrf
                    <template x-if="mode === 'edit'">
                        <input type="hidden" name="_method" value="PATCH">
                    </template>

                    <div class="flex-1 space-y-4 overflow-y-auto overscroll-contain px-5 py-4 pb-8">
                        <div>
                            <label for="fee-classification" class="reo-label">Classification Group</label>
                            <select id="fee-classification" name="classification" x-model="form.classification" required class="reo-select">
                                @foreach($classifications as $cls)
                                    <option value="{{ $cls }}">{{ $cls }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="fee-name" class="reo-label">Category Name</label>
                            <input
                                id="fee-name"
                                type="text"
                                name="name"
                                x-model="form.name"
                                required
                                maxlength="255"
                                placeholder="Undergraduate Thesis, Graduate Thesis, Institutional Funded..."
                                class="reo-input"
                            >
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="fee-amount" class="reo-label">Review Fee (PHP)</label>
                                <input
                                    id="fee-amount"
                                    type="number"
                                    name="fee"
                                    x-model="form.fee"
                                    required
                                    min="0"
                                    max="9999999.99"
                                    step="0.01"
                                    class="reo-input reo-tabular"
                                >
                            </div>
                            <div>
                                <label for="fee-sort" class="reo-label">Sort Order</label>
                                <input
                                    id="fee-sort"
                                    type="number"
                                    name="sort_order"
                                    x-model="form.sort_order"
                                    min="0"
                                    max="65535"
                                    class="reo-input reo-tabular"
                                >
                            </div>
                        </div>

                        <div>
                            <input type="hidden" name="is_active" value="0">
                            <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="h-4 w-4 accent-crimson">
                                <span>Active (visible in submission wizard &amp; public fee schedule)</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                        <button type="button" @click="close()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                        <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="mode === 'edit' ? 'Save Changes' : 'Create Category'"></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoFeesManager', (cfg) => ({
                storeUrl: cfg.storeUrl,
                updateUrlTemplate: cfg.updateUrlTemplate,
                drawerOpen: Boolean(cfg.openOnError),
                mode: 'create',
                form: {
                    id: null,
                    classification: @json(old('classification', $classifications[0] ?? 'Course Requirement')),
                    name: @json(old('name', '')),
                    fee: @json(old('fee', '0.00')),
                    sort_order: @json(old('sort_order', '')),
                    is_active: true,
                },

                get formAction() {
                    return this.mode === 'edit' && this.form.id
                        ? this.updateUrlTemplate.replace('__ID__', encodeURIComponent(this.form.id))
                        : this.storeUrl;
                },

                openCreate(classification = null) {
                    this.mode = 'create';
                    this.form = {
                        id: null,
                        classification: classification || cfg.defaultClassification,
                        name: '',
                        fee: '0.00',
                        sort_order: '',
                        is_active: true,
                    };
                    this.drawerOpen = true;
                },

                openEdit(payload) {
                    this.mode = 'edit';
                    this.form = Object.assign({
                        id: null,
                        classification: cfg.defaultClassification,
                        name: '',
                        fee: '0.00',
                        sort_order: 0,
                        is_active: true,
                    }, payload || {});
                    this.drawerOpen = true;
                },

                close() {
                    this.drawerOpen = false;
                },

                async confirmDelete(event, name, protocolCount) {
                    const note = protocolCount > 0
                        ? ` Existing ${protocolCount} protocol record(s) retain their fee snapshot, but this category will no longer be available.`
                        : '';
                    const ok = await window.reoConfirm({
                        title: 'Delete Fee Category',
                        message: `Delete fee category "${name}"?${note}`,
                        confirmText: 'Delete Category',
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
