@php
    $workspaceConfig = [
        'protocolId' => $protocol->id,
        'isLocked' => (bool) $isLocked,
        'viewerDocuments' => $viewerDocuments,
        'initialDocumentId' => $initialDocumentId,
        'myRemarksByDocument' => $myRemarksByDocument,
        'myEvaluationDocuments' => $myEvaluationDocuments,
        'evaluationUploadConfig' => $evaluationUploadConfig,
        'remarkUrlTemplate' => route('reviewer.protocols.remark', ['protocol' => $protocol->id, 'document' => '__DOC__']),
        'deleteEvaluationUrlTemplate' => route('reviewer.protocols.delete_evaluation', ['protocol' => $protocol->id, 'document' => '__DOC__']),
        'initialDecision' => old('decision', $assignment->decision ?? ''),
        'initialSummaryRemarks' => old('summary_remarks', $assignment->summary_remarks ?? ''),
        'defaultEvalTab' => ($errors->any() || $assignment->isCompleted()) ? 'verdict' : 'annotate',
    ];

    $decisionLabelMap = [
        'approved' => 'Approve (No Revisions Required)',
        'minor_modifications' => 'Minor Modifications Required',
        'major_modifications' => 'Major Modifications Required',
        'disapproved' => 'Disapprove',
    ];
@endphp

<x-layouts.app
    :title="$protocol->display_code . ' Evaluation'"
    :subtitle="$protocol->study_title"
>
    <x-slot:actions>
        <div class="flex items-center gap-2">
            <span class="hidden sm:inline-flex">
                <x-ui.status-badge :status="$protocol->status" />
            </span>
            <a href="{{ route('reviewer.dashboard') }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
                </svg>
                <span class="hidden sm:inline">Review Queue</span>
                <span class="sm:hidden">Queue</span>
            </a>
        </div>
    </x-slot:actions>

    <style>
        @media (max-width: 1023px) {
            #reviewer-doc-stage [aria-label="Document viewer view mode"] {
                display: none;
            }
        }
    </style>

    <div
        x-data="reoReviewerWorkspace(@js($workspaceConfig))"
        @reo:viewer-document-selected.window="onViewerDocumentSelected($event.detail)"
        class="space-y-4"
    >
        {{-- Compact Context Header & Strict SOP 4.3 Blind Identity Strip --}}
        <section class="reo-card px-4 py-3.5 sm:px-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span class="reo-code">{{ $protocol->display_code }}</span>
                        <span class="sm:hidden">
                            <x-ui.status-badge :status="$protocol->status" />
                        </span>
                        <span class="text-xs font-semibold text-ink-secondary">
                            {{ $protocol->review_type?->label() ?? 'Unassigned Track' }}
                        </span>
                        <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                        <span class="reo-tabular text-xs font-medium text-ink-muted">
                            {{ (int) $protocol->current_revision_round > 0 ? 'Revision Round ' . $protocol->current_revision_round : 'Initial Submission' }}
                        </span>
                        <span aria-hidden="true" class="text-ink-muted">&middot;</span>
                        <span class="reo-tabular text-xs font-medium text-ink-muted">
                            {{ $assignment->blind_label }}
                        </span>
                    </div>
                    <h2 class="font-heading text-base sm:text-lg font-bold text-ink leading-snug break-words">{{ $protocol->study_title }}</h2>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                        <span>Category: <strong class="font-semibold text-ink-secondary">{{ $protocol->category_name_snapshot ?: ($protocol->researchCategory?->name ?? 'General') }}</strong></span>
                        @if($protocol->research_type)
                            <span aria-hidden="true">&middot;</span>
                            <span>Type: <strong class="font-semibold text-ink-secondary">{{ $protocol->research_type }}</strong></span>
                        @endif
                    </div>
                </div>

                {{-- Strict SOP 4.3 Blind Identity Enforcement (Tonal Surface) --}}
                <div class="shrink-0 rounded-xl bg-surface-muted/75 px-3.5 py-2.5 lg:max-w-sm">
                    @if($isBlind || $researcherProfile === null)
                        <div class="flex items-center gap-2 text-xs font-semibold text-crimson">
                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                            </svg>
                            <span>Researcher Identity Masked (SOP 4.3 Blind Review)</span>
                        </div>
                        <p class="mt-0.5 text-xs text-ink-muted">OR receipts and investigator CVs are excluded from this dossier.</p>
                    @else
                        <div class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Principal Investigator</div>
                        <div class="mt-0.5 text-sm font-semibold text-ink">{{ $researcherProfile['name'] ?? 'Unavailable' }}</div>
                        <div class="text-xs text-ink-secondary">
                            {{ collect([$researcherProfile['college'] ?? null, $researcherProfile['department'] ?? null, $researcherProfile['program'] ?? null])->filter()->implode(' / ') ?: ucfirst((string) ($researcherProfile['affiliation_type'] ?? 'Internal')) }}
                        </div>
                    @endif
                </div>
            </div>
        </section>

        {{-- Individual Lock Banner --}}
        @if($isLocked)
            <div role="status" class="rounded-xl p-4 {{ $assignment->isCompleted() ? 'bg-emerald-50/80' : 'bg-surface-muted/85' }}">
                <div class="flex items-start gap-3">
                    <div class="mt-0.5 shrink-0 {{ $assignment->isCompleted() ? 'text-status-approved' : 'text-ink-muted' }}">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-ink">
                            {{ $assignment->isCompleted() ? 'Your Evaluation is Submitted & Locked' : 'Evaluation Workspace is Read-Only' }}
                        </h3>
                        <p class="mt-0.5 text-xs sm:text-sm text-ink-secondary">
                            @if($assignment->isCompleted())
                                Decision recorded:
                                <strong class="font-semibold text-ink">{{ $decisionLabelMap[$assignment->decision] ?? ucfirst(str_replace('_', ' ', (string) $assignment->decision)) }}</strong>.
                                @if($assignment->completed_at)
                                    Submitted on <span class="reo-tabular">{{ $assignment->completed_at->format('M d, Y g:i A') }}</span>.
                                @endif
                                Remarks, evaluation sheets, and decision fields are locked for this review round.
                            @else
                                This protocol is currently in {{ $protocol->status?->label() ?? 'non-reviewable' }} status. Document inspection remains available in read-only mode.
                            @endif
                        </p>
                    </div>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div role="alert" class="rounded-xl bg-rose-50/85 p-4 flex items-start gap-3">
                <svg class="h-5 w-5 shrink-0 text-status-action mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                </svg>
                <div class="min-w-0">
                    <p class="text-sm font-bold text-status-action">Please correct the following before submitting:</p>
                    <ul class="mt-1 list-disc space-y-0.5 pl-5 text-sm text-ink-secondary">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        {{-- Clean 3-Tab Mobile Switcher (< lg): Viewer | Files | Evaluate --}}
        <div class="sticky top-[60px] z-20 -mx-4 border-y border-hairline-subtle bg-parchment/95 px-4 py-2 backdrop-blur-sm lg:hidden">
            <div class="reo-segmented grid-cols-3" role="tablist" aria-label="Evaluation workspace sections">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="(mobileTab === 'viewer').toString()"
                    @click="mobileTab = 'viewer'; $nextTick(() => window.dispatchEvent(new Event('resize')))"
                    class="reo-segmented-btn !min-h-[44px] !px-2 !text-xs"
                    :class="mobileTab === 'viewer' ? 'reo-segmented-btn-active' : ''"
                >
                    Viewer
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="(mobileTab === 'documents').toString()"
                    @click="mobileTab = 'documents'"
                    class="reo-segmented-btn !min-h-[44px] !px-2 !text-xs"
                    :class="mobileTab === 'documents' ? 'reo-segmented-btn-active' : ''"
                >
                    <span>Files</span>
                    <span class="reo-tabular text-[11px] opacity-80" x-text="'(' + filteredDocuments.length + ')'"></span>
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="(mobileTab === 'evaluation').toString()"
                    @click="mobileTab = 'evaluation'"
                    class="reo-segmented-btn !min-h-[44px] !px-2 !text-xs"
                    :class="mobileTab === 'evaluation' ? 'reo-segmented-btn-active' : ''"
                >
                    Evaluate
                </button>
            </div>
        </div>

        {{-- Mobile-Only Dossier Files List with Live Remark Badges (< lg when mobileTab === 'documents') --}}
        <section
            aria-label="Protocol dossier files"
            x-show="mobileTab === 'documents'"
            x-cloak
            x-transition:enter="transition-opacity ease-out duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            class="reo-card overflow-hidden lg:hidden"
        >
            <div class="border-b border-hairline-subtle px-4 py-3 space-y-2.5 bg-surface-50">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-ink-secondary">Dossier Files</h3>
                    <span class="reo-tabular text-xs font-semibold text-ink-muted" x-text="filteredDocuments.length + ' file(s)'"></span>
                </div>
                <div>
                    <label for="reviewer-mobile-version-filter" class="sr-only">Filter document version</label>
                    <select id="reviewer-mobile-version-filter" x-model="selectedVersion" class="reo-select !min-h-[40px] !py-1.5 !text-xs">
                        <template x-for="opt in versionOptions" :key="opt.value">
                            <option :value="opt.value" x-text="opt.label"></option>
                        </template>
                    </select>
                </div>
            </div>

            <div class="divide-y divide-hairline-subtle">
                <template x-if="filteredDocuments.length === 0">
                    <div class="p-6 text-center text-sm text-ink-muted">
                        No files match the selected version filter.
                    </div>
                </template>

                <template x-for="doc in filteredDocuments" :key="'mob-' + doc.id">
                    <button
                        type="button"
                        @click="selectDoc(doc)"
                        class="reo-doc-item"
                        :class="activeDocument && String(activeDocument.id) === String(doc.id) ? 'reo-doc-item-active' : ''"
                    >
                        <span
                            class="reo-doc-badge mt-0.5 shrink-0"
                            :class="badgeClassFor(doc)"
                            x-text="(doc.extension || 'FILE').toUpperCase()"
                        ></span>
                        <div class="min-w-0 flex-1">
                            <div class="break-words text-sm font-semibold text-ink" :title="doc.original_filename" x-text="doc.original_filename"></div>
                            <div class="mt-0.5 truncate text-xs text-ink-muted" :title="doc.slot_label" x-text="doc.slot_label || 'Protocol Document'"></div>
                            <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-ink-muted reo-tabular">
                                <span x-text="doc.human_size || formatBytes(doc.size_bytes)"></span>
                                <span x-show="doc.version" x-text="'v' + doc.version"></span>
                                <span x-show="doc.is_downloadable === false" class="font-semibold text-ink-secondary">View-Only</span>
                            </div>
                            <div class="mt-1 flex flex-wrap items-center gap-2" x-show="hasRemark(doc.id)">
                                <span x-show="isActionRequired(doc.id)" class="reo-status reo-status-action !text-[10px]">Action Required</span>
                                <span x-show="!isActionRequired(doc.id) && hasRemark(doc.id)" class="reo-status reo-status-approved !text-[10px]">Remark Saved</span>
                            </div>
                        </div>
                    </button>
                </template>
            </div>
        </section>

        {{-- Calm 2-Pane Evaluation Studio on Desktop / Tabbed on Mobile --}}
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 lg:items-start">
            {{-- Left/Main Pane (7/8 cols): Sticky Unified Document Viewer (PDF.js + DOCX + Image Zoom) --}}
            <div
                id="reviewer-doc-stage"
                :class="mobileTab === 'viewer' ? 'block' : 'hidden lg:block'"
                class="min-w-0 lg:sticky lg:top-[76px] lg:col-span-7 xl:col-span-8"
            >
                <x-ui.document-viewer
                    :protocol-id="$protocol->id"
                    :documents="$viewerDocuments"
                    :initial-document-id="$initialDocumentId"
                    :show-version-filter="true"
                    height-class="lg:h-[calc(100dvh-13.5rem)] lg:min-h-[600px]"
                />
            </div>

            {{-- Right Operational Rail (5/4 cols): Natural Document Flow (No Nested Scrollbar Trap) --}}
            <aside
                aria-label="Structured evaluation panel"
                :class="mobileTab === 'evaluation' ? 'block' : 'hidden lg:block'"
                class="min-w-0 lg:col-span-5 xl:col-span-4"
            >
                <div class="reo-card overflow-hidden flex flex-col">
                    {{-- Focused 2-Tab Rail Switcher --}}
                    <div class="p-2.5 border-b border-hairline-subtle bg-surface-50 shrink-0">
                        <div class="reo-segmented grid-cols-2" role="tablist" aria-label="Evaluation tools">
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(evalRailTab === 'annotate').toString()"
                                @click="evalRailTab = 'annotate'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="evalRailTab === 'annotate' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Annotate &amp; Sheets</span>
                                <span
                                    x-show="annotatedDocsCount > 0"
                                    x-cloak
                                    class="reo-tabular text-[11px] opacity-80"
                                    x-text="'(' + annotatedDocsCount + ')'"
                                ></span>
                            </button>
                            <button
                                type="button"
                                role="tab"
                                :aria-selected="(evalRailTab === 'verdict').toString()"
                                @click="evalRailTab = 'verdict'"
                                class="reo-segmented-btn !min-h-[40px] !px-2 !text-xs"
                                :class="evalRailTab === 'verdict' ? 'reo-segmented-btn-active' : ''"
                            >
                                <span>Final Verdict</span>
                                @if (! $isLocked)
                                    <span class="w-1.5 h-1.5 rounded-full bg-crimson shrink-0" aria-hidden="true"></span>
                                @endif
                            </button>
                        </div>
                    </div>

                    <div class="p-4 sm:p-5">
                        {{-- EVAL TAB 1: PER-DOCUMENT REMARK + CONFIDENTIAL EVALUATION SHEET --}}
                        <div
                            x-show="evalRailTab === 'annotate'"
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-5"
                        >
                            {{-- 1. Per-Document Remark Box (Linked to activeDocument) --}}
                            <div class="space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-bold text-ink">Per-Document Remark</h3>
                                        <p
                                            class="mt-0.5 truncate text-xs text-ink-muted"
                                            :title="activeDocument?.original_filename || ''"
                                            x-text="activeDocument ? ('Active file: ' + activeDocument.original_filename) : 'Select a dossier file to annotate'"
                                        ></p>
                                    </div>
                                    <span
                                        class="shrink-0 text-[11px] font-bold uppercase tracking-wider"
                                        :class="{
                                            'text-status-triage': remarkState === 'saving' || remarkState === 'dirty',
                                            'text-status-approved': remarkState === 'saved',
                                            'text-status-action': remarkState === 'error',
                                            'text-ink-muted': remarkState === 'idle',
                                        }"
                                        x-text="remarkStatusLabel"
                                    ></span>
                                </div>

                                <div>
                                    <label for="doc-remark-textarea" class="reo-label">Review Notes for Selected File</label>
                                    <textarea
                                        id="doc-remark-textarea"
                                        x-model="remarkText"
                                        @input="scheduleRemarkSave()"
                                        :disabled="isLocked || !activeDocument"
                                        rows="4"
                                        placeholder="Record methodological observations, consent gaps, or ethical concerns for this specific document..."
                                        class="reo-textarea"
                                    ></textarea>
                                    <p x-show="remarkError" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="remarkError"></p>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-2.5">
                                    <label class="inline-flex min-h-[44px] cursor-pointer items-center gap-2 text-xs sm:text-sm text-ink-secondary sm:min-h-[36px]">
                                        <input
                                            type="checkbox"
                                            x-model="remarkActionRequired"
                                            @change="onActionRequiredChange()"
                                            :disabled="isLocked || !activeDocument"
                                            class="h-4 w-4 rounded border-hairline-strong accent-crimson"
                                        >
                                        <span class="font-medium text-ink">Action Required</span>
                                    </label>

                                    <button
                                        type="button"
                                        @click="saveActiveRemark(false)"
                                        :disabled="isLocked || !activeDocument || remarkState === 'saving' || remarkText.trim().length === 0"
                                        class="reo-btn reo-btn-secondary reo-btn-sm"
                                    >
                                        <span x-show="remarkState === 'saving'" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                        <span x-text="remarkState === 'saving' ? 'Saving...' : 'Save Remark'"></span>
                                    </button>
                                </div>

                                {{-- Annotated Files Quick-Jump Chips --}}
                                <div x-show="annotatedDocuments.length > 0" x-cloak class="pt-2 border-t border-hairline-subtle space-y-1.5">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-ink-muted">Annotated Files</span>
                                    <div class="flex flex-wrap gap-1.5">
                                        <template x-for="adoc in annotatedDocuments" :key="'ann-' + adoc.id">
                                            <button
                                                type="button"
                                                @click="selectDoc(adoc)"
                                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-medium transition-colors duration-150"
                                                :class="activeDocument && String(activeDocument.id) === String(adoc.id)
                                                    ? 'bg-crimson-50 text-crimson ring-1 ring-crimson/30'
                                                    : 'bg-surface-muted text-ink-secondary hover:bg-surface-subtle'"
                                            >
                                                <span
                                                    class="w-1.5 h-1.5 rounded-full shrink-0"
                                                    :class="isActionRequired(adoc.id) ? 'bg-status-action' : 'bg-status-approved'"
                                                    aria-hidden="true"
                                                ></span>
                                                <span class="truncate max-w-[10rem]" x-text="adoc.slot_label || adoc.original_filename"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            {{-- 2. Confidential Evaluation Sheet Uploader --}}
                            <div class="pt-4 border-t border-hairline-subtle space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 class="text-sm font-bold text-ink">Confidential Evaluation Sheet</h3>
                                        <p class="mt-0.5 text-xs font-semibold text-crimson">
                                            Confidential: Visible to Secretariat &amp; Chair only
                                        </p>
                                    </div>
                                    <span class="reo-tabular text-xs font-semibold text-ink-muted" x-text="evaluationDocs.length + ' attached'"></span>
                                </div>

                                <div x-show="!isLocked">
                                    <label
                                        for="eval-sheet-upload"
                                        @dragover.prevent="evalDragOver = true"
                                        @dragleave.prevent="evalDragOver = false"
                                        @drop.prevent="handleEvalDrop($event)"
                                        class="reo-dropzone !min-h-[96px] !p-3.5 cursor-pointer"
                                        :class="evalDragOver ? 'reo-dropzone-active' : ''"
                                    >
                                        <svg class="h-5 w-5 text-crimson" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                                        </svg>
                                        <span class="text-xs font-semibold text-ink">
                                            Drop signed FR.004 / FR.005 sheet or click to upload
                                        </span>
                                        <span class="text-[11px] text-ink-muted">
                                            PDF, DOC, DOCX (max {{ (int) ($evaluationUploadConfig['max_file_size_mb'] ?? 25) }} MB)
                                        </span>
                                        <input
                                            id="eval-sheet-upload"
                                            type="file"
                                            accept=".pdf,.doc,.docx"
                                            @change="handleEvalFileSelect($event)"
                                            :disabled="uploadingEval"
                                            class="sr-only"
                                        >
                                    </label>

                                    <div x-show="uploadingEval" x-cloak x-transition.opacity.duration.150ms class="mt-2.5 space-y-1.5">
                                        <div class="flex items-center justify-between text-xs font-medium text-ink-secondary">
                                            <span class="truncate" x-text="'Uploading ' + uploadingFilename + '...'"></span>
                                            <span class="reo-tabular font-semibold" x-text="Math.round(uploadProgress * 100) + '%'"></span>
                                        </div>
                                        <div class="reo-progress-track">
                                            <div class="reo-progress-fill" :style="'--progress: ' + uploadProgress"></div>
                                        </div>
                                    </div>

                                    <p x-show="evalUploadError" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="evalUploadError"></p>
                                </div>

                                <div class="space-y-2">
                                    <template x-if="evaluationDocs.length === 0">
                                        <p class="text-xs text-ink-muted">No confidential evaluation sheets uploaded yet.</p>
                                    </template>

                                    <template x-for="evalDoc in evaluationDocs" :key="evalDoc.id">
                                        <div class="flex items-center justify-between gap-2 rounded-xl bg-surface-muted/75 px-3 py-2.5">
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <span
                                                    class="reo-doc-badge shrink-0"
                                                    :class="badgeClassFor(evalDoc)"
                                                    x-text="(evalDoc.extension || 'FILE').toUpperCase()"
                                                ></span>
                                                <div class="min-w-0">
                                                    <a
                                                        :href="evalDoc.download_url || evalDoc.preview_url"
                                                        target="_blank"
                                                        rel="noopener"
                                                        class="block truncate text-xs font-semibold text-ink hover:text-crimson transition-colors duration-150"
                                                        :title="evalDoc.original_filename"
                                                        x-text="evalDoc.original_filename"
                                                    ></a>
                                                    <div class="reo-tabular text-[11px] text-ink-muted" x-text="evalDoc.human_size || formatBytes(evalDoc.size_bytes)"></div>
                                                </div>
                                            </div>

                                            <button
                                                x-show="!isLocked"
                                                type="button"
                                                @click="deleteEvaluationDoc(evalDoc)"
                                                :disabled="deletingEvalId === evalDoc.id"
                                                class="reo-btn-icon shrink-0 text-ink-muted hover:text-status-action"
                                                aria-label="Remove confidential evaluation sheet"
                                                title="Remove sheet"
                                            >
                                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                                </svg>
                                            </button>
                                        </div>
                                    </template>
                                </div>

                                @if (! $isLocked)
                                    <button
                                        type="button"
                                        @click="evalRailTab = 'verdict'"
                                        class="reo-btn reo-btn-primary reo-btn-sm w-full min-h-[44px] mt-1 transition-colors duration-150"
                                    >
                                        Proceed to Final Verdict
                                    </button>
                                @endif
                            </div>
                        </div>

                        {{-- EVAL TAB 2: FINAL EVALUATION VERDICT --}}
                        <div
                            x-show="evalRailTab === 'verdict'"
                            x-cloak
                            x-transition:enter="transition-opacity ease-out duration-150"
                            x-transition:enter-start="opacity-0"
                            x-transition:enter-end="opacity-100"
                            class="space-y-4"
                        >
                            <div>
                                <h3 class="text-sm font-bold text-ink">Final Evaluation Verdict</h3>
                                <p class="mt-0.5 text-xs text-ink-muted">
                                    Select your overall ethical recommendation and summarize required actions for the Committee Chair.
                                </p>
                            </div>

                            <form
                                x-ref="completeForm"
                                method="POST"
                                action="{{ route('reviewer.protocols.complete', $protocol) }}"
                                @submit.prevent="submitFinalEvaluation()"
                                class="space-y-4"
                            >
                                @csrf

                                <fieldset class="space-y-2" :disabled="isLocked || submittingFinal">
                                    <legend class="reo-label">Recommended Decision</legend>
                                    @foreach($decisionOptions as $opt)
                                        @php
                                            $optValue = $opt['value'];
                                            $optLabel = $opt['label'];
                                        @endphp
                                        <label
                                            class="flex min-h-[44px] cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 text-xs sm:text-sm transition-colors duration-150"
                                            :class="decision === '{{ $optValue }}'
                                                ? 'bg-crimson-50/85 ring-1 ring-crimson/35 text-ink font-semibold'
                                                : 'bg-surface-muted/65 text-ink-secondary hover:bg-surface-muted'"
                                        >
                                            <input
                                                type="radio"
                                                name="decision"
                                                value="{{ $optValue }}"
                                                x-model="decision"
                                                class="h-4 w-4 shrink-0 accent-crimson"
                                                required
                                            >
                                            <span>{{ $optLabel }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>

                                <div>
                                    <label for="summary-remarks" class="reo-label">Overall Evaluation Summary</label>
                                    <textarea
                                        id="summary-remarks"
                                        name="summary_remarks"
                                        x-model="summaryRemarks"
                                        :disabled="isLocked || submittingFinal"
                                        rows="5"
                                        minlength="5"
                                        required
                                        placeholder="Summarize your ethical findings, risk-benefit assessment, and specific revisions required from the investigator..."
                                        class="reo-textarea"
                                    ></textarea>
                                    <p class="reo-help-text">Minimum 5 characters. Included in Chair deliberation synthesis (your identity stays anonymized to the researcher).</p>
                                </div>

                                <p x-show="finalError" x-cloak x-transition.opacity.duration.150ms class="reo-error-text" x-text="finalError"></p>

                                @if(! $isLocked)
                                    <button
                                        type="submit"
                                        :disabled="submittingFinal || !decision || summaryRemarks.trim().length < 5"
                                        class="reo-btn reo-btn-primary w-full min-h-[44px] transition-colors duration-150"
                                    >
                                        <span x-show="submittingFinal" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                        <span x-text="submittingFinal ? 'Submitting & Locking...' : 'Submit & Lock Evaluation'"></span>
                                    </button>
                                @else
                                    <div class="rounded-xl bg-surface-muted/80 px-3 py-2.5 text-center text-xs font-semibold uppercase tracking-wider text-ink-muted">
                                        Evaluation Locked
                                    </div>
                                @endif
                            </form>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('reoReviewerWorkspace', (cfg) => ({
                protocolId: cfg.protocolId,
                isLocked: Boolean(cfg.isLocked),
                documents: Array.isArray(cfg.viewerDocuments) ? cfg.viewerDocuments : [],
                selectedVersion: 'current',
                activeDocument: null,
                mobileTab: 'viewer',
                evalRailTab: cfg.defaultEvalTab || 'annotate',

                remarksMap: Object.assign({}, cfg.myRemarksByDocument || {}),
                evaluationDocs: Array.isArray(cfg.myEvaluationDocuments) ? cfg.myEvaluationDocuments : [],
                uploadConfig: cfg.evaluationUploadConfig || {},
                remarkUrlTemplate: cfg.remarkUrlTemplate,
                deleteEvaluationUrlTemplate: cfg.deleteEvaluationUrlTemplate,

                // Per-document remark state
                remarkText: '',
                remarkActionRequired: false,
                remarkState: 'idle', // idle | dirty | saving | saved | error
                remarkError: '',
                _remarkTimer: null,
                _activeRemarkDocId: null,

                // Confidential evaluation upload state
                evalDragOver: false,
                uploadingEval: false,
                uploadingFilename: '',
                uploadProgress: 0,
                evalUploadError: '',
                deletingEvalId: null,

                // Final verdict form state
                decision: cfg.initialDecision || '',
                summaryRemarks: cfg.initialSummaryRemarks || '',
                submittingFinal: false,
                finalError: '',

                init() {
                    const initial = this.documents.find((d) => String(d.id) === String(cfg.initialDocumentId))
                        || this.filteredDocuments[0]
                        || this.documents[0]
                        || null;
                    this.activeDocument = initial;
                    this.syncRemarkFromActive();
                },

                destroy() {
                    if (this._remarkTimer) {
                        window.clearTimeout(this._remarkTimer);
                    }
                },

                get versionOptions() {
                    const versions = new Set();
                    this.documents.forEach((doc) => {
                        if (doc.revision_round !== undefined && doc.revision_round !== null) {
                            versions.add(Number(doc.revision_round));
                        }
                    });
                    const rounds = Array.from(versions).sort((a, b) => b - a);
                    return [
                        { value: 'current', label: 'Latest Active Files' },
                        { value: 'all', label: 'All Versions' },
                        ...rounds.map((r) => ({
                            value: `round-${r}`,
                            label: r === 0 ? 'Original Submission' : `Revision Round ${r}`,
                        })),
                    ];
                },

                get filteredDocuments() {
                    if (this.selectedVersion === 'all') return this.documents;
                    if (this.selectedVersion === 'current') return this.documents.filter((d) => d.is_current !== false);
                    if (String(this.selectedVersion).startsWith('round-')) {
                        const round = Number(String(this.selectedVersion).replace('round-', ''));
                        return this.documents.filter((d) => Number(d.revision_round ?? 0) === round);
                    }
                    return this.documents;
                },

                get annotatedDocuments() {
                    return this.documents.filter((doc) => this.hasRemark(doc.id));
                },

                get annotatedDocsCount() {
                    return this.annotatedDocuments.length;
                },

                get remarkStatusLabel() {
                    if (this.remarkState === 'saving') return 'Saving...';
                    if (this.remarkState === 'saved') return 'Saved';
                    if (this.remarkState === 'dirty') return 'Unsaved';
                    if (this.remarkState === 'error') return 'Save Failed';
                    return this.hasRemark(this.activeDocument?.id) ? 'Saved' : 'No Remark';
                },

                csrfToken() {
                    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                },

                badgeClassFor(doc) {
                    const ext = String(doc?.extension || '').replace(/^\./, '').toLowerCase();
                    if (ext === 'pdf') return 'reo-doc-pdf';
                    if (ext === 'doc' || ext === 'docx') return 'reo-doc-word';
                    if (ext === 'xls' || ext === 'xlsx') return 'reo-doc-excel';
                    if (ext === 'ppt' || ext === 'pptx') return 'reo-doc-ppt';
                    return 'reo-doc-img';
                },

                formatBytes(bytes) {
                    const num = Number(bytes || 0);
                    if (num <= 0) return '0 B';
                    const units = ['B', 'KB', 'MB', 'GB'];
                    const i = Math.min(units.length - 1, Math.floor(Math.log(num) / Math.log(1024)));
                    return (num / Math.pow(1024, i)).toFixed(i === 0 ? 0 : 1) + ' ' + units[i];
                },

                hasRemark(docId) {
                    if (!docId) return false;
                    const entry = this.remarksMap[docId] || this.remarksMap[String(docId)];
                    return Boolean(entry && String(entry.remarks || '').trim().length > 0);
                },

                isActionRequired(docId) {
                    if (!docId) return false;
                    const entry = this.remarksMap[docId] || this.remarksMap[String(docId)];
                    return Boolean(entry && entry.action_required);
                },

                onViewerDocumentSelected(detail) {
                    if (!detail || (detail.protocolId && String(detail.protocolId) !== String(this.protocolId))) {
                        return;
                    }
                    const incoming = detail.document || null;
                    if (String(incoming?.id ?? '') === String(this.activeDocument?.id ?? '')) {
                        return;
                    }
                    this.flushPendingRemark();
                    this.activeDocument = incoming;
                    this.syncRemarkFromActive();
                },

                selectDoc(doc) {
                    if (!doc) return;
                    this.flushPendingRemark();
                    this.activeDocument = doc;
                    this.syncRemarkFromActive();
                    this.mobileTab = 'viewer';
                    this.$nextTick(() => {
                        window.dispatchEvent(new CustomEvent('reo:focus-document', {
                            detail: { protocolId: this.protocolId, documentId: doc.id },
                        }));
                        window.dispatchEvent(new Event('resize'));
                    });
                },

                syncRemarkFromActive() {
                    const doc = this.activeDocument;
                    this._activeRemarkDocId = doc ? doc.id : null;
                    this.remarkError = '';
                    if (!doc) {
                        this.remarkText = '';
                        this.remarkActionRequired = false;
                        this.remarkState = 'idle';
                        return;
                    }
                    const existing = this.remarksMap[doc.id] || this.remarksMap[String(doc.id)] || doc.my_remark || null;
                    this.remarkText = existing ? String(existing.remarks || '') : '';
                    this.remarkActionRequired = existing ? Boolean(existing.action_required) : false;
                    this.remarkState = existing && this.remarkText.trim().length > 0 ? 'saved' : 'idle';
                },

                scheduleRemarkSave() {
                    if (this.isLocked || !this.activeDocument) return;
                    this.remarkError = '';
                    if (this._remarkTimer) {
                        window.clearTimeout(this._remarkTimer);
                        this._remarkTimer = null;
                    }
                    if (this.remarkText.trim().length === 0) {
                        this.remarkState = 'idle';
                        return;
                    }
                    this.remarkState = 'dirty';
                    this._remarkTimer = window.setTimeout(() => {
                        this.saveActiveRemark(true);
                    }, 800);
                },

                onActionRequiredChange() {
                    if (this.isLocked || !this.activeDocument) return;
                    if (this.remarkText.trim().length > 0) {
                        this.saveActiveRemark(true);
                    }
                },

                flushPendingRemark() {
                    if (this._remarkTimer) {
                        window.clearTimeout(this._remarkTimer);
                        this._remarkTimer = null;
                        if (!this.isLocked && this._activeRemarkDocId && this.remarkText.trim().length > 0) {
                            this.persistRemark(this._activeRemarkDocId, this.remarkText.trim(), this.remarkActionRequired, true);
                        }
                    }
                },

                async saveActiveRemark(silent = false) {
                    const doc = this.activeDocument;
                    if (this.isLocked || !doc) return;
                    const trimmed = this.remarkText.trim();
                    if (!trimmed) {
                        this.remarkError = 'Enter remark text before saving.';
                        return;
                    }
                    if (this._remarkTimer) {
                        window.clearTimeout(this._remarkTimer);
                        this._remarkTimer = null;
                    }
                    await this.persistRemark(doc.id, trimmed, this.remarkActionRequired, silent);
                },

                async persistRemark(docId, text, actionRequired, silent = false) {
                    this.remarkState = 'saving';
                    this.remarkError = '';
                    const url = this.remarkUrlTemplate.replace('__DOC__', encodeURIComponent(docId));
                    try {
                        const res = await fetch(url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                remarks: text,
                                action_required: Boolean(actionRequired),
                            }),
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            throw new Error(data.message || 'Unable to save remark.');
                        }
                        this.remarksMap[docId] = {
                            id: data.remark?.id ?? null,
                            remarks: data.remark?.remarks ?? text,
                            action_required: Boolean(data.remark?.action_required ?? actionRequired),
                            updated_at: data.remark?.updated_at ?? new Date().toISOString(),
                        };
                        if (String(this.activeDocument?.id) === String(docId)) {
                            this.remarkState = 'saved';
                        }
                        if (!silent) {
                            window.reoToast('success', 'Remark Saved', 'Your note for this document has been saved.');
                        }
                    } catch (err) {
                        this.remarkState = 'error';
                        this.remarkError = err?.message || 'Unable to save remark.';
                        if (!silent) {
                            window.reoToast('error', 'Save Failed', this.remarkError);
                        }
                    }
                },

                handleEvalDrop(event) {
                    this.evalDragOver = false;
                    const file = event.dataTransfer?.files?.[0];
                    if (file) this.uploadEvaluationFile(file);
                },

                handleEvalFileSelect(event) {
                    const file = event.target?.files?.[0];
                    event.target.value = '';
                    if (file) this.uploadEvaluationFile(file);
                },

                async uploadEvaluationFile(file) {
                    if (this.isLocked || this.uploadingEval) return;
                    this.evalUploadError = '';

                    const allowed = Array.isArray(this.uploadConfig.allowed_extensions)
                        ? this.uploadConfig.allowed_extensions
                        : ['pdf', 'doc', 'docx'];
                    const maxMb = Number(this.uploadConfig.max_file_size_mb || 25);
                    const ext = (file.name.split('.').pop() || '').toLowerCase();

                    if (!allowed.includes(ext)) {
                        this.evalUploadError = 'Only PDF, DOC, and DOCX files are accepted for confidential evaluation sheets.';
                        return;
                    }
                    if (file.size > maxMb * 1024 * 1024) {
                        this.evalUploadError = `File exceeds the ${maxMb} MB maximum size limit.`;
                        return;
                    }

                    this.uploadingEval = true;
                    this.uploadingFilename = file.name;
                    this.uploadProgress = 0.05;

                    try {
                        const initRes = await fetch(this.uploadConfig.init_url || '/api/uploads/init', {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                original_filename: file.name,
                                size_bytes: file.size,
                                mime_type: file.type || null,
                                extension: ext,
                                protocol_id: this.protocolId,
                                role_scope: this.uploadConfig.role_scope || 'reviewer_evaluation',
                                slot_label: 'Reviewer Evaluation Sheet',
                            }),
                        });
                        const initData = await initRes.json().catch(() => ({}));
                        if (!initRes.ok || !initData.token) {
                            throw new Error(initData.message || 'Could not initialize upload session.');
                        }

                        const token = initData.token;
                        this.uploadProgress = 0.15;

                        if (initData.mode === 'presigned_put' && initData.upload_url) {
                            const putRes = await fetch(initData.upload_url, {
                                method: 'PUT',
                                headers: initData.headers || { 'Content-Type': file.type || 'application/octet-stream' },
                                body: file,
                            });
                            if (!putRes.ok) {
                                throw new Error('Cloud storage upload failed. Please retry.');
                            }
                            this.uploadProgress = 0.8;
                        } else {
                            const chunkSize = Number(initData.chunk_size || 2 * 1024 * 1024);
                            const totalChunks = Number(initData.total_chunks || Math.max(1, Math.ceil(file.size / chunkSize)));
                            const tpl = initData.chunk_url_template || `/api/uploads/${token}/chunk/{index}`;

                            for (let index = 0; index < totalChunks; index += 1) {
                                const slice = file.slice(index * chunkSize, Math.min(file.size, (index + 1) * chunkSize));
                                const chunkUrl = tpl.replace('{index}', String(index));
                                const chunkRes = await fetch(chunkUrl, {
                                    method: 'PUT',
                                    credentials: 'same-origin',
                                    headers: {
                                        'Content-Type': 'application/octet-stream',
                                        Accept: 'application/json',
                                        'X-CSRF-TOKEN': this.csrfToken(),
                                        'X-Requested-With': 'XMLHttpRequest',
                                    },
                                    body: slice,
                                });
                                if (!chunkRes.ok) {
                                    const chunkErr = await chunkRes.json().catch(() => ({}));
                                    throw new Error(chunkErr.message || `Chunk ${index + 1} upload failed.`);
                                }
                                this.uploadProgress = 0.15 + ((index + 1) / totalChunks) * 0.65;
                            }
                        }

                        const completeRes = await fetch(`/api/uploads/${encodeURIComponent(token)}/complete`, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({}),
                        });
                        const completeData = await completeRes.json().catch(() => ({}));
                        if (!completeRes.ok) {
                            throw new Error(completeData.message || 'File verification failed.');
                        }
                        this.uploadProgress = 0.9;

                        const attachRes = await fetch(this.uploadConfig.attach_url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({
                                token,
                                slot_label: 'Reviewer Evaluation Sheet',
                            }),
                        });
                        const attachData = await attachRes.json().catch(() => ({}));
                        if (!attachRes.ok) {
                            throw new Error(attachData.message || 'Unable to attach evaluation sheet.');
                        }

                        if (attachData.document) {
                            this.evaluationDocs = [attachData.document, ...this.evaluationDocs];
                        }
                        this.uploadProgress = 1;
                        window.reoToast('success', 'Sheet Uploaded', 'Confidential evaluation sheet attached.');
                    } catch (err) {
                        this.evalUploadError = err?.message || 'Upload failed. Please try again.';
                        window.reoToast('error', 'Upload Failed', this.evalUploadError);
                    } finally {
                        this.uploadingEval = false;
                        this.uploadingFilename = '';
                        this.uploadProgress = 0;
                    }
                },

                async deleteEvaluationDoc(evalDoc) {
                    if (this.isLocked || this.deletingEvalId) return;
                    const confirmed = await window.reoConfirm({
                        title: 'Remove Evaluation Sheet',
                        message: `Remove "${evalDoc.original_filename}" from your confidential evaluation uploads?`,
                        confirmText: 'Remove Sheet',
                        cancelText: 'Cancel',
                        variant: 'danger',
                    });
                    if (!confirmed) return;

                    this.deletingEvalId = evalDoc.id;
                    const url = this.deleteEvaluationUrlTemplate.replace('__DOC__', encodeURIComponent(evalDoc.id));
                    try {
                        const res = await fetch(url, {
                            method: 'DELETE',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': this.csrfToken(),
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                        });
                        const data = await res.json().catch(() => ({}));
                        if (!res.ok) {
                            throw new Error(data.message || 'Unable to remove sheet.');
                        }
                        this.evaluationDocs = this.evaluationDocs.filter((item) => String(item.id) !== String(evalDoc.id));
                        window.reoToast('success', 'Removed', 'Confidential evaluation sheet removed.');
                    } catch (err) {
                        window.reoToast('error', 'Delete Failed', err?.message || 'Unable to remove sheet.');
                    } finally {
                        this.deletingEvalId = null;
                    }
                },

                async submitFinalEvaluation() {
                    if (this.isLocked || this.submittingFinal) return;
                    this.finalError = '';
                    if (!this.decision) {
                        this.finalError = 'Select a recommended ethical decision before submitting.';
                        return;
                    }
                    if (this.summaryRemarks.trim().length < 5) {
                        this.finalError = 'Provide at least 5 characters in your evaluation summary.';
                        return;
                    }

                    this.flushPendingRemark();

                    const confirmed = await window.reoConfirm({
                        title: 'Submit and Lock Evaluation',
                        message: 'Once submitted, your remarks, confidential evaluation sheets, and final decision will be locked for this review round and transmitted to the Committee Chair. Proceed?',
                        confirmText: 'Submit & Lock',
                        cancelText: 'Keep Reviewing',
                        variant: 'primary',
                    });
                    if (!confirmed) return;

                    this.submittingFinal = true;
                    this.$refs.completeForm.submit();
                },
            }));
        });
    </script>
</x-layouts.app>
