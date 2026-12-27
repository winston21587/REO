@php
    $classifications = $categoriesByClassification->keys()->values()->all();
@endphp

<x-layouts.app
    title="Submit Research Protocol"
    subtitle="3-step guided digital intake with automatic offline draft protection and resumable file uploads"
>
    <x-slot:actions>
        <a href="{{ route('researcher.dashboard') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            <span class="hidden sm:inline">Back to My Protocols</span>
            <span class="sm:hidden">Protocols</span>
        </a>
    </x-slot:actions>

    @if (! ($canSubmitCheck['can_submit'] ?? true))
        <div class="w-full max-w-5xl mx-auto mb-6 rounded-xl bg-rose-50/85 p-4 flex items-start gap-3" role="alert">
            <svg class="w-5 h-5 shrink-0 text-status-action mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
            </svg>
            <div class="min-w-0 space-y-1">
                <p class="text-xs font-bold uppercase tracking-wider text-status-action">Submission Rate Limit Active</p>
                @foreach (($canSubmitCheck['reasons'] ?? []) as $reason)
                    <p class="text-sm text-ink-secondary">{{ $reason }}</p>
                @endforeach
                <p class="text-xs text-ink-muted">You may continue drafting and uploading files locally; submit once the cooldown resets.</p>
            </div>
        </div>
    @endif

    <div
        x-data="reoSubmissionWizard({
            userId: @js($userId),
            draftKey: 'new-protocol',
            submitUrl: @js(route('researcher.protocols.store')),
            requirements: @js($requirementsJson),
            categories: @js($categoriesJson),
            limits: @js($uploadLimits)
        })"
        x-effect="
            if (selectedCategory && fields.project_type !== selectedCategory.classification) {
                fields.project_type = selectedCategory.classification;
            }
        "
        class="w-full max-w-5xl mx-auto space-y-6"
    >
        {{-- Persistent Connection & Offline Draft Banner --}}
        <section
            class="reo-card px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 transition-colors duration-150"
            :class="{
                '!bg-rose-50/85': !isOnline,
                '!bg-amber-50/85': isOnline && (isReconnecting || errorCount > 0),
                'bg-surface-card': isOnline && !isReconnecting && errorCount === 0
            }"
            aria-live="polite"
        >
            <div class="flex items-center gap-3 min-w-0 flex-1">
                <div class="inline-flex items-center shrink-0">
                    <template x-if="!isOnline">
                        <span class="inline-flex items-center gap-1.5 rounded-md bg-rose-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider leading-none text-status-action">
                            <span class="w-1.5 h-1.5 rounded-full bg-status-action shrink-0" aria-hidden="true"></span>
                            <span>Offline</span>
                        </span>
                    </template>
                    <template x-if="isOnline && isReconnecting">
                        <span class="inline-flex items-center gap-1.5 rounded-md bg-amber-100 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider leading-none text-status-triage">
                            <span class="w-1.5 h-1.5 rounded-full bg-status-triage shrink-0" aria-hidden="true"></span>
                            <span>Reconnecting</span>
                        </span>
                    </template>
                    <template x-if="isOnline && !isReconnecting">
                        <span class="inline-flex items-center gap-1.5 rounded-md bg-emerald-100/90 px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider leading-none text-status-approved">
                            <span class="w-1.5 h-1.5 rounded-full bg-status-approved shrink-0" aria-hidden="true"></span>
                            <span>Online</span>
                        </span>
                    </template>
                </div>

                <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium leading-snug text-ink" x-text="syncStatusLabel"></p>
                    <p
                        x-show="!isOnline"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0"
                        x-transition:enter-end="opacity-100"
                        class="text-xs text-ink-muted mt-0.5 leading-snug"
                    >
                        Saved locally on this device. Uploads auto-resume when online.
                    </p>
                    <p
                        x-show="restoredFromDraft && isOnline"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0"
                        x-transition:enter-end="opacity-100"
                        class="text-xs text-ink-muted mt-0.5 leading-snug"
                    >
                        Restored your saved local draft from this browser.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    type="button"
                    x-show="errorCount > 0 || pausedCount > 0"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    @click="retryAllFailed()"
                    class="reo-btn reo-btn-secondary reo-btn-sm"
                >
                    Retry Uploads
                </button>
                <button
                    type="button"
                    x-show="restoredFromDraft || files.length > 0 || fields.study_title"
                    x-cloak
                    x-transition.opacity.duration.150ms
                    @click="clearDraft()"
                    class="reo-btn reo-btn-ghost reo-btn-sm text-status-action hover:text-status-action"
                >
                    Clear Draft
                </button>
            </div>
        </section>

        {{-- 3-Step Wizard Stepper --}}
        <nav class="reo-card p-2" aria-label="Submission steps">
            <ol class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <li>
                    <button
                        type="button"
                        @click="goToStep(1)"
                        class="w-full min-h-[48px] px-4 py-2.5 rounded-lg text-left flex items-center justify-between gap-3 transition-colors duration-150 active:scale-[0.99]"
                        :class="step === 1 ? 'bg-crimson text-white' : 'bg-surface-muted/70 text-ink hover:bg-surface-muted'"
                    >
                        <span class="min-w-0">
                            <span class="block text-[11px] font-bold uppercase tracking-wider" :class="step === 1 ? 'text-white/90' : 'text-ink-muted'">Step 1</span>
                            <span class="block text-sm font-semibold leading-snug">Protocol &amp; Classification</span>
                        </span>
                        <span
                            x-show="canProceedStep1 && step !== 1"
                            x-cloak
                            class="reo-status reo-status-approved shrink-0"
                        >Ready</span>
                    </button>
                </li>
                <li>
                    <button
                        type="button"
                        @click="goToStep(2)"
                        class="w-full min-h-[48px] px-4 py-2.5 rounded-lg text-left flex items-center justify-between gap-3 transition-colors duration-150 active:scale-[0.99]"
                        :class="step === 2 ? 'bg-crimson text-white' : 'bg-surface-muted/70 text-ink hover:bg-surface-muted'"
                    >
                        <span class="min-w-0">
                            <span class="block text-[11px] font-bold uppercase tracking-wider" :class="step === 2 ? 'text-white/90' : 'text-ink-muted'">Step 2</span>
                            <span class="block text-sm font-semibold leading-snug">Compliance Dossier</span>
                        </span>
                        <span
                            class="text-xs font-bold reo-tabular shrink-0"
                            :class="step === 2 ? 'text-white' : (missingMandatoryRequirements.length === 0 ? 'text-status-approved' : 'text-ink-muted')"
                            x-text="(mandatoryRequirements.length - missingMandatoryRequirements.length) + '/' + mandatoryRequirements.length"
                        ></span>
                    </button>
                </li>
                <li>
                    <button
                        type="button"
                        @click="goToStep(3)"
                        class="w-full min-h-[48px] px-4 py-2.5 rounded-lg text-left flex items-center justify-between gap-3 transition-colors duration-150 active:scale-[0.99]"
                        :class="step === 3 ? 'bg-crimson text-white' : 'bg-surface-muted/70 text-ink hover:bg-surface-muted'"
                    >
                        <span class="min-w-0">
                            <span class="block text-[11px] font-bold uppercase tracking-wider" :class="step === 3 ? 'text-white/90' : 'text-ink-muted'">Step 3</span>
                            <span class="block text-sm font-semibold leading-snug">Review &amp; Submit</span>
                        </span>
                        <span
                            x-show="canSubmit && pendingCount === 0 && step !== 3"
                            x-cloak
                            class="reo-status reo-status-approved shrink-0"
                        >Ready</span>
                    </button>
                </li>
            </ol>
        </nav>

        {{-- Global Step Error Banner --}}
        <div
            x-show="submitError"
            x-cloak
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-120"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            role="alert"
            class="rounded-xl bg-rose-50/85 px-4 py-3.5 text-sm text-status-action font-medium flex items-start gap-2.5"
        >
            <svg class="w-5 h-5 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
            </svg>
            <span x-text="submitError"></span>
        </div>

        {{-- ================================================================
             STEP 1: Protocol & Classification
           ================================================================ --}}
        <section
            x-show="step === 1"
            x-transition:enter="transition ease-out duration-180"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="reo-card overflow-hidden"
        >
            <div class="reo-card-header bg-surface-50">
                <div>
                    <h2 class="font-heading text-base font-bold text-ink">Step 1: Protocol Details &amp; Fee Classification</h2>
                    <p class="text-xs text-ink-muted mt-0.5">
                        Select your project classification and research category to calculate the applicable ethics review fee.
                    </p>
                </div>
            </div>

            <div class="reo-card-body space-y-6">
                {{-- Project Type Cards --}}
                <div class="space-y-2">
                    <span class="reo-label">Project Classification *</span>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        @foreach ($classifications as $classification)
                            @php
                                $countForClass = $categoriesByClassification->get($classification)?->count() ?? 0;
                            @endphp
                            <button
                                type="button"
                                @click="
                                    fields.project_type = @js($classification);
                                    if (selectedCategory && selectedCategory.classification !== @js($classification)) {
                                        fields.research_category_id = '';
                                    }
                                "
                                class="p-4 rounded-lg text-left transition-colors duration-150 active:scale-[0.99] min-h-[72px]"
                                :class="fields.project_type === @js($classification)
                                    ? 'bg-crimson-50/85 ring-1 ring-crimson/35 text-ink'
                                    : 'bg-surface-muted/70 hover:bg-surface-muted text-ink'"
                            >
                                <span class="block text-sm font-bold" :class="fields.project_type === @js($classification) ? 'text-crimson' : 'text-ink'">{{ $classification }}</span>
                                <span class="block text-xs text-ink-muted mt-1 reo-tabular">{{ $countForClass }} category option(s)</span>
                            </button>
                        @endforeach
                    </div>
                    <p x-show="formErrors.project_type" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="formErrors.project_type?.[0]"></p>
                </div>

                {{-- Category Selector + Live Synced Fee Display --}}
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                    <div class="lg:col-span-8">
                        <label for="research_category_id" class="reo-label">Research Category *</label>
                        <select
                            id="research_category_id"
                            x-model="fields.research_category_id"
                            @change="if (selectedCategory) { fields.project_type = selectedCategory.classification; }"
                            class="reo-select"
                            :aria-invalid="Boolean(formErrors.research_category_id).toString()"
                        >
                            <option value="">Select research category</option>
                            <template
                                x-for="cat in (fields.project_type ? categories.filter((c) => c.classification === fields.project_type) : categories)"
                                :key="cat.id"
                            >
                                <option
                                    :value="String(cat.id)"
                                    x-text="cat.name + ' (PHP ' + Number(cat.fee).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ')'"
                                ></option>
                            </template>
                        </select>
                        <p x-show="formErrors.research_category_id" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="formErrors.research_category_id?.[0]"></p>
                    </div>

                    <div class="lg:col-span-4 rounded-lg bg-surface-muted/75 px-4 py-3.5">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Applicable Review Fee</div>
                        <div class="mt-1 font-heading text-xl font-extrabold text-ink reo-tabular">
                            <span x-show="selectedCategory" x-text="'PHP ' + Number(selectedCategory?.fee || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            <span x-show="!selectedCategory" class="text-ink-muted font-semibold text-base">Select category</span>
                        </div>
                        <p class="text-[11px] text-ink-muted mt-0.5" x-text="selectedCategory ? selectedCategory.classification : 'Verified against CV and OR'"></p>
                    </div>
                </div>

                {{-- Study Title --}}
                <div>
                    <label for="study_title" class="reo-label">Full Study Title *</label>
                    <textarea
                        id="study_title"
                        x-model="fields.study_title"
                        rows="3"
                        maxlength="500"
                        placeholder="Enter the exact study title as printed on your Application Form (FR.002)"
                        class="reo-textarea"
                        :aria-invalid="Boolean(formErrors.study_title).toString()"
                    ></textarea>
                    <div class="flex items-center justify-between gap-2 mt-1">
                        <p x-show="formErrors.study_title" x-cloak x-transition.opacity.duration.150ms class="reo-error-text !mt-0" x-text="formErrors.study_title?.[0]"></p>
                        <span class="text-xs text-ink-muted reo-tabular ml-auto" x-text="(fields.study_title || '').length + ' / 500'"></span>
                    </div>
                </div>

                {{-- Research Type + Conditional Adviser + Optional OR Number --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="research_type" class="reo-label">Research Methodology / Type *</label>
                        <select
                            id="research_type"
                            x-model="fields.research_type"
                            class="reo-select"
                            :aria-invalid="Boolean(formErrors.research_type).toString()"
                        >
                            <option value="">Select research type</option>
                            @foreach ($researchTypes as $type)
                                <option value="{{ $type }}">{{ $type }}</option>
                            @endforeach
                        </select>
                        <p x-show="formErrors.research_type" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="formErrors.research_type?.[0]"></p>
                    </div>

                    <div>
                        <label for="or_number" class="reo-label">Official Receipt (OR) Number (Optional)</label>
                        <input
                            id="or_number"
                            type="text"
                            x-model="fields.or_number"
                            maxlength="100"
                            placeholder="Enter WMSU Cashier OR number if already paid"
                            class="reo-input reo-tabular"
                        >
                        <p class="reo-help-text">You may also attach or update your OR inside the protocol workspace after intake.</p>
                    </div>
                </div>

                {{-- Conditional Adviser Name (Required for Course Requirement) --}}
                <div
                    x-show="fields.project_type === 'Course Requirement' || selectedCategory?.classification === 'Course Requirement'"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-120"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                >
                    <div class="max-w-lg">
                        <label for="adviser_name" class="reo-label">Thesis / Dissertation Adviser Name *</label>
                        <input
                            id="adviser_name"
                            type="text"
                            x-model="fields.adviser_name"
                            maxlength="255"
                            placeholder="Full name and academic title of your research adviser"
                            class="reo-input"
                            :aria-invalid="Boolean(formErrors.adviser_name).toString()"
                        >
                        <p x-show="formErrors.adviser_name" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="formErrors.adviser_name?.[0]"></p>
                        <p class="reo-help-text">Required for all undergraduate, master's, and doctoral Course Requirement studies.</p>
                    </div>
                </div>
            </div>

            <div class="reo-card-footer justify-end">
                <button
                    type="button"
                    @click="nextStep()"
                    class="reo-btn reo-btn-primary w-full sm:w-auto"
                >
                    <span>Continue to Documents</span>
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                    </svg>
                </button>
            </div>
        </section>

        {{-- ================================================================
             STEP 2: Compliance Dossier Checklist (Drag-and-Drop + Quota Meter)
           ================================================================ --}}
        <section
            x-show="step === 2"
            x-cloak
            x-transition:enter="transition ease-out duration-180"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="space-y-6"
        >
            {{-- Sticky Payload Quota & Required Progress Meter --}}
            <div class="sticky top-[64px] z-20 reo-card p-3 sm:p-4 bg-surface-card/95 backdrop-blur-sm">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 items-center">
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-bold uppercase tracking-wider text-ink-muted">Mandatory Dossier Progress</span>
                            <span
                                class="font-bold reo-tabular"
                                :class="missingMandatoryRequirements.length === 0 ? 'text-status-approved' : 'text-ink'"
                                x-text="(mandatoryRequirements.length - missingMandatoryRequirements.length) + ' / ' + mandatoryRequirements.length + ' Required'"
                            ></span>
                        </div>
                        <div class="reo-progress-track">
                            <div
                                class="reo-progress-fill"
                                :class="missingMandatoryRequirements.length === 0 ? 'reo-progress-fill-success' : ''"
                                :style="'--progress: ' + (mandatoryRequirements.length ? ((mandatoryRequirements.length - missingMandatoryRequirements.length) / mandatoryRequirements.length) : 0)"
                            ></div>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs reo-tabular">
                            <span class="font-bold uppercase tracking-wider text-ink-muted">Payload Quota</span>
                            <span :class="isOverQuota ? 'font-bold text-status-action' : 'font-semibold text-ink'">
                                <span x-text="totalMbFormatted + ' / ' + maxTotalFormatted"></span>
                                <span> &middot; </span>
                                <span x-text="totalFilesCount + ' / ' + limits.maxFiles + ' Files'"></span>
                            </span>
                        </div>
                        <div class="reo-progress-track">
                            <div
                                class="reo-progress-fill"
                                :class="{
                                    'reo-progress-fill-danger': isOverQuota,
                                    'reo-progress-fill-warning': !isOverQuota && quotaPercent >= 80,
                                    'reo-progress-fill-success': !isOverQuota && quotaPercent < 80 && allFilesUploaded
                                }"
                                :style="'--progress: ' + Math.min(1, quotaPercent / 100)"
                            ></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Quick Batch Auto-Match Upload --}}
            <div class="reo-card overflow-hidden">
                <div class="reo-card-header bg-surface-50">
                    <div class="min-w-0">
                        <h2 class="font-heading text-base font-bold text-ink">Quick Batch Auto-Match Upload</h2>
                        <p class="text-xs text-ink-muted mt-0.5 max-w-[74ch]">
                            Drop or select multiple files at once &mdash; REO automatically assigns each file to its matching document slot by filename (e.g., FR.002, Protocol, CV, FR.004, OR).
                        </p>
                    </div>
                    <button
                        type="button"
                        x-show="batchSummary"
                        x-cloak
                        @click="clearBatchSummary()"
                        class="reo-btn reo-btn-ghost reo-btn-sm shrink-0"
                    >
                        Clear Summary
                    </button>
                </div>

                <div class="p-4 sm:p-5 space-y-4">
                    <div
                        @dragover.prevent="batchDragOver = true"
                        @dragleave.prevent="batchDragOver = false"
                        @drop="handleBatchDrop($event)"
                        class="reo-dropzone"
                        :class="batchDragOver ? 'reo-dropzone-active' : ''"
                    >
                        <input
                            type="file"
                            id="reo-batch-auto-match-input"
                            :accept="batchAcceptString"
                            multiple
                            @change="handleBatchInput($event)"
                            class="sr-only"
                        >
                        <div class="flex flex-col items-center gap-2 text-center">
                            <div class="w-9 h-9 rounded-full bg-crimson-50 text-crimson flex items-center justify-center shrink-0" aria-hidden="true">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                </svg>
                            </div>
                            <p class="text-xs sm:text-sm font-medium text-ink">
                                Drag and drop multiple dossier files here, or
                                <label for="reo-batch-auto-match-input" class="font-bold text-crimson hover:underline cursor-pointer">
                                    select multiple files
                                </label>
                            </p>
                            <p class="text-[11px] text-ink-muted reo-tabular">
                                Supports PDF, Word (.DOC/.DOCX), and images (.JPG/.PNG/.WEBP) &middot; Auto-queued with offline resumable protection
                            </p>
                        </div>
                    </div>

                    {{-- Live Batch Assignment Summary --}}
                    <div
                        x-show="batchSummary"
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 -translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        class="rounded-xl bg-surface-50 border border-hairline-subtle overflow-hidden"
                        aria-live="polite"
                    >
                        <div class="px-4 py-3 border-b border-hairline-subtle flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-ink">Batch Assignment Summary</span>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    class="reo-status reo-status-approved reo-tabular"
                                    x-text="(batchSummary?.matched?.length || 0) + ' Matched'"
                                ></span>
                                <span
                                    x-show="(batchSummary?.unmatched?.length || 0) > 0"
                                    class="reo-status reo-status-triage reo-tabular"
                                    x-text="(batchSummary?.unmatched?.length || 0) + ' Needs Slot'"
                                ></span>
                                <span
                                    x-show="(batchSummary?.skipped?.length || 0) > 0"
                                    class="reo-status reo-status-action reo-tabular"
                                    x-text="(batchSummary?.skipped?.length || 0) + ' Skipped'"
                                ></span>
                            </div>
                        </div>

                        <div class="divide-y divide-hairline-subtle">
                            {{-- Matched Files --}}
                            <div x-show="(batchSummary?.matched?.length || 0) > 0" class="p-3.5 sm:p-4 space-y-2">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-status-approved">Auto-Assigned Slots</p>
                                <ul class="space-y-1.5">
                                    <template x-for="item in (batchSummary?.matched || [])" :key="item.id">
                                        <li class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 rounded-lg bg-surface-card px-3 py-2 text-xs">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <svg class="w-4 h-4 shrink-0 text-status-approved" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                                </svg>
                                                <span class="font-medium text-ink truncate" :title="item.fileName" x-text="item.fileName"></span>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0 pl-6 sm:pl-0">
                                                <span class="text-ink-muted" aria-hidden="true">&rarr;</span>
                                                <span class="font-semibold text-ink-secondary" x-text="item.requirementName"></span>
                                            </div>
                                        </li>
                                    </template>
                                </ul>
                            </div>

                            {{-- Unmatched Files with Inline 1-Click Slot Pickers --}}
                            <div x-show="(batchSummary?.unmatched?.length || 0) > 0" class="p-3.5 sm:p-4 space-y-2.5 bg-amber-50/45">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-status-triage">Needs Manual Slot Selection</p>
                                <div class="space-y-2">
                                    <template x-for="item in (batchSummary?.unmatched || [])" :key="item.id">
                                        <div class="rounded-lg bg-surface-card p-3 flex flex-col md:flex-row md:items-center justify-between gap-2.5">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-semibold text-ink break-words sm:truncate" :title="item.fileName" x-text="item.fileName"></p>
                                                <p class="text-[11px] text-ink-muted mt-0.5">
                                                    <span class="reo-tabular" x-text="formatBytes(item.sizeBytes)"></span>
                                                    <span> &middot; </span>
                                                    <span x-text="item.reason"></span>
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-2 shrink-0 w-full md:w-auto">
                                                <select
                                                    :aria-label="'Assign document slot for ' + item.fileName"
                                                    @change="if ($event.target.value) { assignUnmatchedFile(item.id, $event.target.value); $event.target.value = ''; }"
                                                    class="reo-select !py-1.5 !text-xs flex-1 md:w-64"
                                                >
                                                    <option value="">Assign to document slot...</option>
                                                    <template x-for="req in compatibleRequirementsForExtension(item.extension)" :key="'pick-' + item.id + '-' + req.id">
                                                        <option
                                                            :value="String(req.id)"
                                                            x-text="req.name + (filesForSlot(req.id).length > 0 ? (req.is_multiple ? ' (' + filesForSlot(req.id).length + ' attached)' : ' (replaces current)') : '')"
                                                        ></option>
                                                    </template>
                                                </select>
                                                <button
                                                    type="button"
                                                    @click="dismissUnmatchedFile(item.id)"
                                                    class="reo-btn reo-btn-ghost reo-btn-sm text-ink-muted shrink-0"
                                                >
                                                    Dismiss
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            {{-- Skipped / Rejected Files --}}
                            <div x-show="(batchSummary?.skipped?.length || 0) > 0" class="p-3.5 sm:p-4 space-y-2 bg-rose-50/45">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-status-action">Skipped Files</p>
                                <ul class="space-y-1.5">
                                    <template x-for="item in (batchSummary?.skipped || [])" :key="item.id">
                                        <li class="rounded-lg bg-surface-card px-3 py-2 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-1">
                                            <span class="font-medium text-ink truncate" :title="item.fileName" x-text="item.fileName"></span>
                                            <span class="text-[11px] font-medium text-status-action" x-text="item.reason"></span>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Required Documents Group --}}
            <div class="reo-card overflow-hidden">
                <div class="reo-card-header bg-surface-50">
                    <div>
                        <h2 class="font-heading text-base font-bold text-ink">Required Documents</h2>
                        <p class="text-xs text-ink-muted mt-0.5">
                            Every slot below must have at least 1 valid file uploaded before final submission. Max {{ $uploadLimits['maxFileMb'] ?? 25 }} MB per file.
                        </p>
                    </div>
                    <span class="reo-status reo-status-action" x-show="missingMandatoryRequirements.length > 0" x-text="missingMandatoryRequirements.length + ' Missing'"></span>
                    <span class="reo-status reo-status-approved" x-show="missingMandatoryRequirements.length === 0" x-cloak>Complete</span>
                </div>

                <div class="divide-y divide-hairline-subtle">
                    <template x-for="req in mandatoryRequirements" :key="req.id">
                        <div class="p-4 sm:p-5 space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-bold text-ink" x-text="req.name"></h3>
                                        <span class="reo-doc-badge reo-doc-img" x-text="req.file_type"></span>
                                        <span x-show="req.is_multiple" class="text-[11px] font-medium text-ink-muted">Multiple files supported</span>
                                    </div>
                                    <p x-show="req.description" class="text-xs text-ink-muted mt-1 max-w-[68ch]" x-text="req.description"></p>
                                </div>

                                <div class="shrink-0">
                                    <span x-show="filesForSlot(req.id).length > 0" class="reo-status reo-status-approved">Attached</span>
                                    <span x-show="filesForSlot(req.id).length === 0" class="reo-status reo-status-action">Required</span>
                                </div>
                            </div>

                            {{-- Drag-and-Drop Dropzone --}}
                            <div
                                @dragover.prevent="dragOverSlot = req.id"
                                @dragleave.prevent="if (dragOverSlot === req.id) dragOverSlot = null"
                                @drop="handleDrop(req, $event)"
                                class="reo-dropzone"
                                :class="dragOverSlot === req.id ? 'reo-dropzone-active' : ''"
                            >
                                <input
                                    type="file"
                                    :id="'req-file-' + req.id"
                                    :accept="acceptStringFor(req)"
                                    :multiple="Boolean(req.is_multiple)"
                                    @change="handleFileInput(req, $event)"
                                    class="sr-only"
                                >
                                <p class="text-xs sm:text-sm font-medium text-ink">
                                    Drag and drop file here, or
                                    <label :for="'req-file-' + req.id" class="font-bold text-crimson hover:underline cursor-pointer">
                                        browse from device
                                    </label>
                                </p>
                                <p class="text-[11px] text-ink-muted reo-tabular">
                                    Accepted: <span x-text="(req.allowed_extensions || []).map((e) => '.' + e.toUpperCase()).join(', ') || req.file_type"></span>
                                    &middot; Max {{ $uploadLimits['maxFileMb'] ?? 25 }} MB per file
                                </p>
                            </div>

                            {{-- Client Validation Error --}}
                            <p x-show="slotErrors[req.id]" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="slotErrors[req.id]"></p>

                            {{-- Staged File Chips / Progress Rows --}}
                            <div x-show="filesForSlot(req.id).length > 0" x-cloak x-transition.opacity.duration.150ms class="space-y-2">
                                <template x-for="file in filesForSlot(req.id)" :key="file.id">
                                    <div class="rounded-lg bg-surface-muted/75 px-3.5 py-2.5 space-y-2">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-semibold text-ink break-words sm:truncate" :title="file.originalFilename" x-text="file.originalFilename"></p>
                                                <div class="flex flex-wrap items-center gap-x-2 text-[11px] text-ink-muted reo-tabular mt-0.5">
                                                    <span x-text="formatBytes(file.sizeBytes)"></span>
                                                    <span x-show="file.status === 'uploaded'" class="font-bold uppercase tracking-wider text-status-approved">Uploaded</span>
                                                    <span x-show="file.status === 'uploading' || file.status === 'queued'" class="font-bold uppercase tracking-wider text-status-assigned" x-text="'Uploading ' + file.progressPct + '%'"></span>
                                                    <span x-show="file.status === 'paused_offline' || file.status === 'local_only'" class="font-bold uppercase tracking-wider text-status-triage">Saved Offline (Paused)</span>
                                                    <span x-show="file.status === 'error'" class="font-bold uppercase tracking-wider text-status-action">Failed</span>
                                                </div>
                                            </div>

                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <button
                                                    type="button"
                                                    x-show="file.status === 'error' || file.status === 'paused_offline'"
                                                    @click="retryFile(file.id)"
                                                    class="reo-btn reo-btn-secondary reo-btn-sm"
                                                >
                                                    Retry
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="removeFile(file.id)"
                                                    class="reo-btn reo-btn-ghost reo-btn-sm text-status-action"
                                                >
                                                    Remove
                                                </button>
                                            </div>
                                        </div>

                                        <div class="reo-progress-track">
                                            <div
                                                class="reo-progress-fill"
                                                :class="{
                                                    'reo-progress-fill-success': file.status === 'uploaded',
                                                    'reo-progress-fill-warning': file.status === 'paused_offline' || file.status === 'local_only',
                                                    'reo-progress-fill-danger': file.status === 'error'
                                                }"
                                                :style="'--progress: ' + (Math.max(0, Math.min(100, Number(file.progressPct) || 0)) / 100)"
                                            ></div>
                                        </div>

                                        <p x-show="file.errorMessage" x-cloak class="text-xs font-semibold text-status-action" x-text="file.errorMessage"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Collapsible Optional Documents Group --}}
            <div x-show="optionalRequirements.length > 0" x-data="{ openOptional: true }" class="reo-card overflow-hidden">
                <button
                    type="button"
                    @click="openOptional = !openOptional"
                    class="w-full reo-card-header bg-surface-50 text-left hover:bg-surface-muted transition-colors"
                    :aria-expanded="openOptional.toString()"
                >
                    <div>
                        <h2 class="font-heading text-base font-bold text-ink">Optional &amp; Supporting Documents</h2>
                        <p class="text-xs text-ink-muted mt-0.5">
                            Include Official Receipt, Exempt Review Form (FR.006), or supplementary permits if applicable.
                        </p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="text-xs font-semibold text-ink-muted reo-tabular" x-text="optionalRequirements.length + ' slot(s)'"></span>
                        <svg
                            class="w-5 h-5 text-ink-muted transition-transform duration-150"
                            :class="openOptional ? 'rotate-180' : ''"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.75"
                            aria-hidden="true"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                        </svg>
                    </div>
                </button>

                <div
                    x-show="openOptional"
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-120"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="divide-y divide-hairline-subtle"
                >
                    <template x-for="req in optionalRequirements" :key="req.id">
                        <div class="p-4 sm:p-5 space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-sm font-bold text-ink" x-text="req.name"></h3>
                                        <span class="reo-doc-badge reo-doc-img" x-text="req.file_type"></span>
                                        <span x-show="req.is_multiple" class="text-[11px] font-medium text-ink-muted">Multiple files supported</span>
                                    </div>
                                    <p x-show="req.description" class="text-xs text-ink-muted mt-1 max-w-[68ch]" x-text="req.description"></p>
                                </div>
                                <span x-show="filesForSlot(req.id).length > 0" class="reo-status reo-status-approved shrink-0" x-text="filesForSlot(req.id).length + ' Attached'"></span>
                                <span x-show="filesForSlot(req.id).length === 0" class="reo-status reo-status-neutral shrink-0">Optional</span>
                            </div>

                            <div
                                @dragover.prevent="dragOverSlot = req.id"
                                @dragleave.prevent="if (dragOverSlot === req.id) dragOverSlot = null"
                                @drop="handleDrop(req, $event)"
                                class="reo-dropzone"
                                :class="dragOverSlot === req.id ? 'reo-dropzone-active' : ''"
                            >
                                <input
                                    type="file"
                                    :id="'opt-file-' + req.id"
                                    :accept="acceptStringFor(req)"
                                    :multiple="Boolean(req.is_multiple)"
                                    @change="handleFileInput(req, $event)"
                                    class="sr-only"
                                >
                                <p class="text-xs sm:text-sm font-medium text-ink">
                                    Drag and drop file here, or
                                    <label :for="'opt-file-' + req.id" class="font-bold text-crimson hover:underline cursor-pointer">
                                        browse from device
                                    </label>
                                </p>
                                <p class="text-[11px] text-ink-muted reo-tabular">
                                    Accepted: <span x-text="(req.allowed_extensions || []).map((e) => '.' + e.toUpperCase()).join(', ') || req.file_type"></span>
                                    &middot; Max {{ $uploadLimits['maxFileMb'] ?? 25 }} MB per file
                                </p>
                            </div>

                            <p x-show="slotErrors[req.id]" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="slotErrors[req.id]"></p>

                            <div x-show="filesForSlot(req.id).length > 0" x-cloak x-transition.opacity.duration.150ms class="space-y-2">
                                <template x-for="file in filesForSlot(req.id)" :key="file.id">
                                    <div class="rounded-lg bg-surface-muted/75 px-3.5 py-2.5 space-y-2">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-semibold text-ink break-words sm:truncate" :title="file.originalFilename" x-text="file.originalFilename"></p>
                                                <div class="flex flex-wrap items-center gap-x-2 text-[11px] text-ink-muted reo-tabular mt-0.5">
                                                    <span x-text="formatBytes(file.sizeBytes)"></span>
                                                    <span x-show="file.status === 'uploaded'" class="font-bold uppercase tracking-wider text-status-approved">Uploaded</span>
                                                    <span x-show="file.status === 'uploading' || file.status === 'queued'" class="font-bold uppercase tracking-wider text-status-assigned" x-text="'Uploading ' + file.progressPct + '%'"></span>
                                                    <span x-show="file.status === 'paused_offline' || file.status === 'local_only'" class="font-bold uppercase tracking-wider text-status-triage">Saved Offline (Paused)</span>
                                                    <span x-show="file.status === 'error'" class="font-bold uppercase tracking-wider text-status-action">Failed</span>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-1.5 shrink-0">
                                                <button
                                                    type="button"
                                                    x-show="file.status === 'error' || file.status === 'paused_offline'"
                                                    @click="retryFile(file.id)"
                                                    class="reo-btn reo-btn-secondary reo-btn-sm"
                                                >
                                                    Retry
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="removeFile(file.id)"
                                                    class="reo-btn reo-btn-ghost reo-btn-sm text-status-action"
                                                >
                                                    Remove
                                                </button>
                                            </div>
                                        </div>

                                        <div class="reo-progress-track">
                                            <div
                                                class="reo-progress-fill"
                                                :class="{
                                                    'reo-progress-fill-success': file.status === 'uploaded',
                                                    'reo-progress-fill-warning': file.status === 'paused_offline' || file.status === 'local_only',
                                                    'reo-progress-fill-danger': file.status === 'error'
                                                }"
                                                :style="'--progress: ' + (Math.max(0, Math.min(100, Number(file.progressPct) || 0)) / 100)"
                                            ></div>
                                        </div>

                                        <p x-show="file.errorMessage" x-cloak class="text-xs font-semibold text-status-action" x-text="file.errorMessage"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <button type="button" @click="prevStep()" class="reo-btn reo-btn-secondary w-full sm:w-auto">
                    Back to Details
                </button>
                <button type="button" @click="nextStep()" class="reo-btn reo-btn-primary w-full sm:w-auto">
                    Continue to Review
                </button>
            </div>
        </section>

        {{-- ================================================================
             STEP 3: Review & Atomic Idempotent Submit
           ================================================================ --}}
        <section
            x-show="step === 3"
            x-cloak
            x-transition:enter="transition ease-out duration-180"
            x-transition:enter-start="opacity-0 translate-y-1.5"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="space-y-6"
        >
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-8 space-y-6 min-w-0">
                    {{-- Metadata Summary --}}
                    <div class="reo-card overflow-hidden">
                        <div class="reo-card-header bg-surface-50">
                            <h2 class="font-heading text-base font-bold text-ink">Protocol Metadata Summary</h2>
                            <button type="button" @click="goToStep(1)" class="reo-btn reo-btn-ghost reo-btn-sm text-crimson">
                                Edit Details
                            </button>
                        </div>

                        <dl class="divide-y divide-hairline-subtle text-sm">
                            <div class="px-5 py-3.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Study Title</dt>
                                <dd class="sm:col-span-2 font-semibold text-ink" x-text="fields.study_title || 'Not entered'"></dd>
                            </div>
                            <div class="px-5 py-3.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Classification</dt>
                                <dd class="sm:col-span-2 text-ink" x-text="selectedCategory ? (selectedCategory.classification + ': ' + selectedCategory.name) : 'Not selected'"></dd>
                            </div>
                            <div class="px-5 py-3.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Review Fee</dt>
                                <dd class="sm:col-span-2 font-bold text-ink reo-tabular" x-text="selectedCategory ? ('PHP ' + Number(selectedCategory.fee).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })) : 'N/A'"></dd>
                            </div>
                            <div class="px-5 py-3.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Research Type</dt>
                                <dd class="sm:col-span-2 text-ink" x-text="fields.research_type || 'Not selected'"></dd>
                            </div>
                            <div x-show="fields.adviser_name" class="px-5 py-3.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Adviser Name</dt>
                                <dd class="sm:col-span-2 text-ink" x-text="fields.adviser_name"></dd>
                            </div>
                            <div class="px-5 py-3.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Official Receipt No.</dt>
                                <dd class="sm:col-span-2 text-ink reo-tabular" x-text="fields.or_number || 'To be provided after intake'"></dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Uploaded Files Ledger --}}
                    <div class="reo-ledger-wrap">
                        <div class="reo-card-header bg-surface-50">
                            <h2 class="font-heading text-base font-bold text-ink">
                                Attached Dossier Files (<span class="reo-tabular" x-text="totalFilesCount"></span>)
                            </h2>
                            <button type="button" @click="goToStep(2)" class="reo-btn reo-btn-ghost reo-btn-sm text-crimson">
                                Edit Files
                            </button>
                        </div>

                        {{-- Mobile File List (< md) --}}
                        <div class="md:hidden divide-y divide-hairline-subtle">
                            <template x-if="files.length === 0">
                                <div class="p-6 text-center text-xs text-ink-muted">
                                    No files attached yet. Return to Step 2 to upload required documents.
                                </div>
                            </template>
                            <template x-for="file in files" :key="'mob-' + file.id">
                                <div class="p-4 space-y-1.5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-xs font-bold text-ink" x-text="file.slotLabel"></span>
                                        <span x-show="file.status === 'uploaded'" class="reo-status reo-status-approved">Uploaded</span>
                                        <span x-show="file.status === 'uploading' || file.status === 'queued'" class="reo-status reo-status-assigned" x-text="file.progressPct + '%'"></span>
                                        <span x-show="file.status === 'paused_offline' || file.status === 'local_only'" class="reo-status reo-status-triage">Paused</span>
                                        <span x-show="file.status === 'error'" class="reo-status reo-status-action">Error</span>
                                    </div>
                                    <p class="text-xs text-ink-secondary break-words" x-text="file.originalFilename"></p>
                                    <p class="text-[11px] text-ink-muted reo-tabular" x-text="formatBytes(file.sizeBytes)"></p>
                                </div>
                            </template>
                        </div>

                        <div class="hidden md:block reo-ledger-scroll">
                            <table class="reo-ledger-table">
                                <thead>
                                    <tr>
                                        <th scope="col" class="reo-ledger-th">Document Slot</th>
                                        <th scope="col" class="reo-ledger-th">File Name</th>
                                        <th scope="col" class="reo-ledger-th">Size</th>
                                        <th scope="col" class="reo-ledger-th">Upload Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-if="files.length === 0">
                                        <tr>
                                            <td colspan="4" class="reo-ledger-td text-center text-ink-muted py-6">
                                                No files attached yet. Return to Step 2 to upload required documents.
                                            </td>
                                        </tr>
                                    </template>
                                    <template x-for="file in files" :key="file.id">
                                        <tr class="reo-ledger-row">
                                            <td class="reo-ledger-td font-semibold text-ink" x-text="file.slotLabel"></td>
                                            <td class="reo-ledger-td text-ink-secondary max-w-xs truncate" :title="file.originalFilename" x-text="file.originalFilename"></td>
                                            <td class="reo-ledger-td reo-tabular whitespace-nowrap" x-text="formatBytes(file.sizeBytes)"></td>
                                            <td class="reo-ledger-td whitespace-nowrap">
                                                <span x-show="file.status === 'uploaded'" class="reo-status reo-status-approved">Uploaded</span>
                                                <span x-show="file.status === 'uploading' || file.status === 'queued'" class="reo-status reo-status-assigned" x-text="file.progressPct + '%'"></span>
                                                <span x-show="file.status === 'paused_offline' || file.status === 'local_only'" class="reo-status reo-status-triage">Paused</span>
                                                <span x-show="file.status === 'error'" class="reo-status reo-status-action">Error</span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                {{-- Right Sticky Submission Readiness Card --}}
                <div class="lg:col-span-4 min-w-0">
                    <div class="reo-card overflow-hidden">
                        <div class="reo-card-header bg-surface-50">
                            <h2 class="font-heading text-base font-bold text-ink">Submission Readiness</h2>
                        </div>

                        <div class="reo-card-body space-y-3 text-xs">
                            <div class="flex items-center justify-between gap-2 py-1.5 border-b border-hairline-subtle">
                                <span class="text-ink-secondary">Connection status</span>
                                <span :class="isOnline ? 'reo-status reo-status-approved' : 'reo-status reo-status-action'" x-text="isOnline ? 'Online' : 'Offline'"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2 py-1.5 border-b border-hairline-subtle">
                                <span class="text-ink-secondary">Protocol details</span>
                                <span :class="canProceedStep1 ? 'reo-status reo-status-approved' : 'reo-status reo-status-action'" x-text="canProceedStep1 ? 'Complete' : 'Incomplete'"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2 py-1.5 border-b border-hairline-subtle">
                                <span class="text-ink-secondary">Mandatory documents</span>
                                <span :class="missingMandatoryRequirements.length === 0 ? 'reo-status reo-status-approved' : 'reo-status reo-status-action'" x-text="missingMandatoryRequirements.length === 0 ? 'All Attached' : (missingMandatoryRequirements.length + ' Missing')"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2 py-1.5 border-b border-hairline-subtle">
                                <span class="text-ink-secondary">File uploads synced</span>
                                <span :class="pendingCount === 0 && errorCount === 0 && files.length > 0 ? 'reo-status reo-status-approved' : 'reo-status reo-status-triage'" x-text="pendingCount === 0 && errorCount === 0 && files.length > 0 ? 'Verified' : (pendingCount + ' Pending')"></span>
                            </div>
                            <div class="flex items-center justify-between gap-2 py-1.5">
                                <span class="text-ink-secondary">Payload quota</span>
                                <span class="font-semibold reo-tabular" :class="isOverQuota ? 'text-status-action' : 'text-ink'" x-text="totalMbFormatted + ' / ' + maxTotalFormatted"></span>
                            </div>

                            <p class="pt-2 text-xs text-ink-muted leading-relaxed">
                                Submitting locks this initial package for REO Secretariat intake screening. Duplicate submissions are prevented automatically via your idempotency key.
                            </p>

                            <div class="pt-3 space-y-2">
                                <button
                                    type="button"
                                    @click="submitProtocol()"
                                    :disabled="!canSubmit || pendingCount > 0 || submitting"
                                    class="reo-btn reo-btn-primary w-full"
                                >
                                    <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                    <span x-text="submitting ? 'Submitting protocol...' : (pendingCount > 0 ? 'Waiting for uploads...' : 'Submit Research Protocol')"></span>
                                </button>

                                <button type="button" @click="prevStep()" class="reo-btn reo-btn-secondary w-full">
                                    Back to Dossier Checklist
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-layouts.app>
