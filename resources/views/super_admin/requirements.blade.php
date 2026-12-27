@php
    $reqConfig = [
        'storeUrl' => route('super_admin.requirements.store'),
        'updateUrlTemplate' => route('super_admin.requirements.update', ['requirement' => '__ID__']),
        'defaultFileType' => $allowedFileTypes[0] ?? 'PDF',
        'openOnError' => $errors->any(),
    ];

    $badgeForType = static function (string $fileType): string {
        return match ($fileType) {
            'PDF' => 'reo-doc-pdf',
            'Word' => 'reo-doc-word',
            'PDF,Others' => 'reo-doc-ppt',
            default => 'reo-doc-img',
        };
    };
@endphp

<x-layouts.app
    title="Document Requirements Matrix"
    subtitle="Control mandatory submission slots, accepted file formats, and SOP 4.3 reviewer visibility permissions."
>
    <x-slot:actions>
        <button
            type="button"
            onclick="window.dispatchEvent(new CustomEvent('reo:open-requirement-drawer'))"
            class="reo-btn reo-btn-primary min-h-[44px] px-2.5 transition-colors duration-150 sm:px-4"
            aria-label="Add Requirement"
            title="Add Requirement"
        >
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            <span class="hidden sm:inline">Add Requirement</span>
        </button>
    </x-slot:actions>

    <div
        x-data="reoRequirementsManager(@js($reqConfig))"
        @reo:open-requirement-drawer.window="openCreate()"
        class="space-y-6"
    >
        @if($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50/80 p-4">
                <div class="flex items-start gap-3">
                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-status-action" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
                    </svg>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-bold text-status-action">Please fix the following errors:</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-ink-secondary break-words">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endif

        {{-- KPI Strip --}}
        <div class="reo-kpi-strip grid-cols-1 gap-px bg-hairline-subtle sm:grid-cols-3">
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Total Requirements</div>
                <div class="reo-kpi-value mt-1 text-2xl">{{ number_format((int) $totalRequirements) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Configured dossier upload slots</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Mandatory Active</div>
                <div class="reo-kpi-value mt-1 text-2xl text-crimson">{{ number_format((int) $mandatoryCount) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Required before protocol submission</p>
            </div>
            <div class="reo-kpi-cell bg-surface-card">
                <div class="reo-kpi-label">Reviewer-Restricted</div>
                <div class="reo-kpi-value mt-1 text-2xl text-status-triage">{{ number_format((int) $reviewerRestrictedCount) }}</div>
                <p class="mt-1 text-xs text-ink-muted">Hidden from reviewers (e.g. CV, Official Receipt)</p>
            </div>
        </div>

        {{-- Dense Requirements Ledger --}}
        <div class="reo-ledger-wrap">
            @if($requirements->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No document requirements configured"
                        description="Define required PDF and Word documents for the researcher submission checklist."
                    >
                        <button type="button" @click="openCreate()" class="reo-btn reo-btn-primary">
                            Add First Requirement
                        </button>
                    </x-ui.empty-state>
                </div>
            @else
                {{-- Desktop Dense Table --}}
                <div class="reo-ledger-scroll hidden lg:block">
                    <table class="reo-ledger-table">
                        <thead>
                            <tr>
                                <th scope="col" class="reo-ledger-th w-16">Order</th>
                                <th scope="col" class="reo-ledger-th">Document Requirement</th>
                                <th scope="col" class="reo-ledger-th">Accepted Formats</th>
                                <th scope="col" class="reo-ledger-th">Submission Policy</th>
                                <th scope="col" class="reo-ledger-th">Reviewer Access</th>
                                <th scope="col" class="reo-ledger-th text-right">Files</th>
                                <th scope="col" class="reo-ledger-th">Status</th>
                                <th scope="col" class="reo-ledger-th text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($requirements as $req)
                                @php
                                    $exts = $extensionsByType[$req->file_type] ?? ['pdf'];
                                    $reqPayload = [
                                        'id' => $req->id,
                                        'name' => $req->name,
                                        'slug' => $req->slug,
                                        'description' => $req->description ?? '',
                                        'file_type' => $req->file_type,
                                        'is_mandatory' => (bool) $req->is_mandatory,
                                        'is_multiple' => (bool) $req->is_multiple,
                                        'is_viewable_for_reviewer' => (bool) $req->is_viewable_for_reviewer,
                                        'is_downloadable_for_reviewer' => (bool) ($req->is_viewable_for_reviewer && $req->is_downloadable_for_reviewer),
                                        'sort_order' => (int) $req->sort_order,
                                        'is_active' => (bool) $req->is_active,
                                    ];
                                @endphp
                                <tr class="reo-ledger-row transition-colors duration-150">
                                    <td class="reo-ledger-td reo-tabular font-semibold text-ink-muted">
                                        #{{ $req->sort_order }}
                                    </td>
                                    <td class="reo-ledger-td max-w-md">
                                        <div class="font-semibold text-ink">{{ $req->name }}</div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-2">
                                            <span class="reo-code text-[11px]">{{ $req->slug }}</span>
                                        </div>
                                        @if($req->description)
                                            <p class="mt-1 line-clamp-2 text-xs text-ink-muted" title="{{ $req->description }}">
                                                {{ $req->description }}
                                            </p>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <span class="reo-doc-badge {{ $badgeForType($req->file_type) }}">{{ $req->file_type }}</span>
                                        <div class="mt-1 text-[11px] uppercase tracking-wide text-ink-muted">
                                            {{ implode(', ', $exts) }}
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <div class="flex flex-col items-start gap-1">
                                            <span class="reo-status {{ $req->is_mandatory ? 'reo-status-action' : 'reo-status-neutral' }}">
                                                {{ $req->is_mandatory ? 'Mandatory' : 'Optional' }}
                                            </span>
                                            <span class="text-xs text-ink-muted">
                                                {{ $req->is_multiple ? 'Multiple files allowed' : 'Single file slot' }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        @if(! $req->is_viewable_for_reviewer)
                                            <span class="reo-status reo-status-triage">Hidden from Reviewer</span>
                                            <div class="mt-0.5 text-xs text-ink-muted">Secretariat &amp; Chair only</div>
                                        @elseif($req->is_downloadable_for_reviewer)
                                            <span class="reo-status reo-status-approved">View &amp; Download</span>
                                        @else
                                            <span class="reo-status reo-status-assigned">View-Only</span>
                                            <div class="mt-0.5 text-xs text-ink-muted">Download blocked</div>
                                        @endif
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap text-right text-ink-secondary reo-tabular">
                                        {{ number_format((int) $req->documents_count) }}
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap">
                                        <span class="reo-status {{ $req->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                            {{ $req->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td class="reo-ledger-td whitespace-nowrap text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" @click='openEdit(@json($reqPayload))' class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">
                                                Edit
                                            </button>
                                            <form
                                                method="POST"
                                                action="{{ route('super_admin.requirements.destroy', $req) }}"
                                                @submit.prevent="confirmDelete($event, @js($req->name), {{ (int) $req->documents_count }})"
                                                class="inline"
                                            >
                                                @csrf
                                                @method('DELETE')
                                                <button
                                                    type="submit"
                                                    class="reo-btn-icon text-ink-muted transition-colors duration-150 hover:text-status-action"
                                                    aria-label="Delete {{ $req->name }}"
                                                    title="Delete requirement"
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

                {{-- Mobile Responsive Cards (< lg) --}}
                <div class="divide-y divide-hairline-subtle lg:hidden">
                    @foreach($requirements as $req)
                        @php
                            $reqPayload = [
                                'id' => $req->id,
                                'name' => $req->name,
                                'slug' => $req->slug,
                                'description' => $req->description ?? '',
                                'file_type' => $req->file_type,
                                'is_mandatory' => (bool) $req->is_mandatory,
                                'is_multiple' => (bool) $req->is_multiple,
                                'is_viewable_for_reviewer' => (bool) $req->is_viewable_for_reviewer,
                                'is_downloadable_for_reviewer' => (bool) ($req->is_viewable_for_reviewer && $req->is_downloadable_for_reviewer),
                                'sort_order' => (int) $req->sort_order,
                                'is_active' => (bool) $req->is_active,
                            ];
                        @endphp
                        <div class="reo-ledger-mobile-card space-y-2.5 transition-colors duration-150">
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1">
                                <span class="reo-status {{ $req->is_active ? 'reo-status-approved' : 'reo-status-neutral' }}">
                                    {{ $req->is_active ? 'Active' : 'Inactive' }}
                                </span>
                                <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                <span class="reo-status {{ $req->is_mandatory ? 'reo-status-action' : 'reo-status-neutral' }}">
                                    {{ $req->is_mandatory ? 'Mandatory' : 'Optional' }}
                                </span>
                                <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                                <span class="reo-tabular text-xs font-semibold text-ink-muted">#{{ $req->sort_order }}</span>
                            </div>

                            <div class="min-w-0">
                                <div class="font-semibold leading-snug text-ink break-words">{{ $req->name }}</div>
                                @if($req->description)
                                    <p class="mt-0.5 text-xs text-ink-muted break-words">{{ $req->description }}</p>
                                @endif
                                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                    <span class="reo-code max-w-full overflow-x-auto text-[11px]">{{ $req->slug }}</span>
                                    <span class="reo-doc-badge {{ $badgeForType($req->file_type) }}">{{ $req->file_type }}</span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xs text-ink-muted">
                                <span>
                                    @if(! $req->is_viewable_for_reviewer)
                                        Hidden from Reviewer
                                    @elseif($req->is_downloadable_for_reviewer)
                                        Reviewer: View &amp; Download
                                    @else
                                        Reviewer: View-Only
                                    @endif
                                </span>
                                <span aria-hidden="true">&middot;</span>
                                <span>{{ $req->is_multiple ? 'Multiple files' : 'Single slot' }}</span>
                                <span aria-hidden="true">&middot;</span>
                                <span class="reo-tabular">{{ number_format((int) $req->documents_count) }} attached</span>
                            </div>

                            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-hairline-subtle pt-2.5">
                                <button type="button" @click='openEdit(@json($reqPayload))' class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">Edit</button>
                                <form
                                    method="POST"
                                    action="{{ route('super_admin.requirements.destroy', $req) }}"
                                    @submit.prevent="confirmDelete($event, @js($req->name), {{ (int) $req->documents_count }})"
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
        </div>

        {{-- Add / Edit Requirement Drawer --}}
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
            aria-labelledby="req-drawer-title"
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
                        <h2 id="req-drawer-title" class="text-base font-bold text-ink" x-text="mode === 'edit' ? 'Edit Document Requirement' : 'Add Document Requirement'"></h2>
                        <p class="mt-0.5 text-xs text-ink-muted">Enforced dynamically across upload validation and reviewer policy checks.</p>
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
                            <label for="req-name" class="reo-label">Requirement Name</label>
                            <input id="req-name" type="text" name="name" x-model="form.name" required maxlength="255" placeholder="Application Form (FR.002)" class="reo-input">
                        </div>

                        <div>
                            <label for="req-slug" class="reo-label">Unique Slug (Optional)</label>
                            <input id="req-slug" type="text" name="slug" x-model="form.slug" maxlength="100" placeholder="Auto-generated if left blank" class="reo-input font-mono text-xs">
                            <p class="reo-help-text">Lowercase letters, digits, and hyphens only (e.g. curriculum-vitae).</p>
                        </div>

                        <div>
                            <label for="req-description" class="reo-label">Guidance / Description</label>
                            <textarea id="req-description" name="description" x-model="form.description" rows="3" maxlength="2000" placeholder="Explain what investigators should upload in this slot..." class="reo-textarea"></textarea>
                        </div>

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label for="req-file-type" class="reo-label">Accepted File Type</label>
                                <select id="req-file-type" name="file_type" x-model="form.file_type" required class="reo-select">
                                    @foreach($allowedFileTypes as $ft)
                                        <option value="{{ $ft }}">{{ $ft }} ({{ strtoupper(implode(', ', $extensionsByType[$ft] ?? [])) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="req-sort" class="reo-label">Sort Order</label>
                                <input id="req-sort" type="number" name="sort_order" x-model="form.sort_order" min="0" max="65535" class="reo-input reo-tabular">
                            </div>
                        </div>

                        <div class="space-y-2 rounded-lg bg-surface-muted/70 p-3.5">
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Submission Behavior</p>

                            <input type="hidden" name="is_mandatory" value="0">
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_mandatory" value="1" x-model="form.is_mandatory" class="h-4 w-4 shrink-0 accent-crimson">
                                <span>Mandatory for protocol submission</span>
                            </label>

                            <input type="hidden" name="is_multiple" value="0">
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_multiple" value="1" x-model="form.is_multiple" class="h-4 w-4 shrink-0 accent-crimson">
                                <span>Allow multiple files in this slot</span>
                            </label>

                            <input type="hidden" name="is_active" value="0">
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2.5 text-sm font-medium text-ink">
                                <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="h-4 w-4 shrink-0 accent-crimson">
                                <span>Active on submission checklist</span>
                            </label>
                        </div>

                        <div class="space-y-3 rounded-lg bg-surface-muted/70 p-3.5">
                            <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">SOP 4.3 Reviewer Access Control</p>

                            <input type="hidden" name="is_viewable_for_reviewer" value="0">
                            <label class="flex min-h-[44px] cursor-pointer items-start gap-2.5 text-sm">
                                <input
                                    type="checkbox"
                                    name="is_viewable_for_reviewer"
                                    value="1"
                                    x-model="form.is_viewable_for_reviewer"
                                    @change="if (!form.is_viewable_for_reviewer) form.is_downloadable_for_reviewer = false"
                                    class="mt-0.5 h-4 w-4 shrink-0 accent-crimson"
                                >
                                <span>
                                    <span class="block font-semibold text-ink">Viewable by Assigned Reviewers</span>
                                    <span class="block text-xs text-ink-muted">Uncheck for confidential administrative files (CV, Official Receipt).</span>
                                </span>
                            </label>

                            <input type="hidden" name="is_downloadable_for_reviewer" value="0">
                            <label
                                class="flex min-h-[44px] items-start gap-2.5 text-sm"
                                :class="form.is_viewable_for_reviewer ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'"
                            >
                                <input
                                    type="checkbox"
                                    name="is_downloadable_for_reviewer"
                                    value="1"
                                    x-model="form.is_downloadable_for_reviewer"
                                    :disabled="!form.is_viewable_for_reviewer"
                                    class="mt-0.5 h-4 w-4 shrink-0 accent-crimson"
                                >
                                <span>
                                    <span class="block font-semibold text-ink">Downloadable by Assigned Reviewers</span>
                                    <span class="block text-xs text-ink-muted">Automatically disabled when reviewer viewing is turned off.</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center justify-end gap-2 border-t border-hairline bg-surface-50 px-5 py-3.5">
                        <button type="button" @click="close()" class="reo-btn reo-btn-secondary transition-colors duration-150">Cancel</button>
                        <button type="submit" class="reo-btn reo-btn-primary transition-colors duration-150" x-text="mode === 'edit' ? 'Save Requirement' : 'Create Requirement'"></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoRequirementsManager', (cfg) => ({
                storeUrl: cfg.storeUrl,
                updateUrlTemplate: cfg.updateUrlTemplate,
                drawerOpen: Boolean(cfg.openOnError),
                mode: 'create',
                form: {
                    id: null,
                    name: @json(old('name', '')),
                    slug: @json(old('slug', '')),
                    description: @json(old('description', '')),
                    file_type: @json(old('file_type', $allowedFileTypes[0] ?? 'PDF')),
                    is_mandatory: true,
                    is_multiple: false,
                    is_viewable_for_reviewer: true,
                    is_downloadable_for_reviewer: true,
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
                        name: '',
                        slug: '',
                        description: '',
                        file_type: cfg.defaultFileType,
                        is_mandatory: true,
                        is_multiple: false,
                        is_viewable_for_reviewer: true,
                        is_downloadable_for_reviewer: true,
                        sort_order: '',
                        is_active: true,
                    };
                    this.drawerOpen = true;
                },

                openEdit(payload) {
                    this.mode = 'edit';
                    const viewable = Boolean(payload?.is_viewable_for_reviewer);
                    this.form = Object.assign({
                        id: null,
                        name: '',
                        slug: '',
                        description: '',
                        file_type: cfg.defaultFileType,
                        is_mandatory: true,
                        is_multiple: false,
                        is_viewable_for_reviewer: true,
                        is_downloadable_for_reviewer: true,
                        sort_order: 0,
                        is_active: true,
                    }, payload || {}, {
                        is_viewable_for_reviewer: viewable,
                        is_downloadable_for_reviewer: viewable ? Boolean(payload?.is_downloadable_for_reviewer) : false,
                    });
                    this.drawerOpen = true;
                },

                close() {
                    this.drawerOpen = false;
                },

                async confirmDelete(event, name, docCount) {
                    const extra = docCount > 0
                        ? ` Existing ${docCount} attached document(s) will retain their label snapshot.`
                        : '';
                    const ok = await window.reoConfirm({
                        title: 'Delete Document Requirement',
                        message: `Delete requirement "${name}"?${extra}`,
                        confirmText: 'Delete Requirement',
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
