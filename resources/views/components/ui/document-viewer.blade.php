@props([
    'protocolId' => null,
    'documents' => [],
    'initialDocumentId' => null,
    'showVersionFilter' => true,
    'heightClass' => 'h-[72vh] min-h-[540px]',
])

<div
    x-data="reoDocumentViewer({
        protocolId: @js($protocolId),
        documents: @js($documents),
        initialDocumentId: @js($initialDocumentId),
        initialVersion: 'current',
        initialMobileTab: 'viewer'
    })"
    :class="isFullscreen ? 'reo-viewer-fullscreen' : ''"
    @reo:focus-document.window="
        if (!$event.detail?.protocolId || String($event.detail.protocolId) === String(@js($protocolId))) {
            if ($event.detail?.documentId) {
                const existsInCurrent = filteredDocuments.some((d) => String(d.id) === String($event.detail.documentId));
                if (!existsInCurrent) {
                    selectedVersion = 'all';
                }
                selectDocument($event.detail.documentId);
            }
        }
    "
    @reo:document-deleted.window="
        if (!$event.detail?.protocolId || String($event.detail.protocolId) === String(@js($protocolId))) {
            const deletedId = $event.detail?.deletedId;
            const restoredId = $event.detail?.restoredDocumentId;
            if (deletedId) {
                documents = documents
                    .filter((d) => String(d.id) !== String(deletedId))
                    .map((d) => restoredId && String(d.id) === String(restoredId) ? { ...d, is_current: true } : d);
                if (String(selectedId) === String(deletedId)) {
                    selectedId = filteredDocuments[0]?.id ?? documents[0]?.id ?? null;
                }
            }
        }
    "
    {{ $attributes->merge(['class' => 'reo-card relative overflow-hidden flex flex-col min-h-[540px] h-[72vh] ' . $heightClass]) }}
>
    {{-- Row 1: Top Document Selector Bar & Primary Actions (Full-Width Single-Canvas Viewer) --}}
    <div class="flex flex-wrap items-center justify-between gap-2 px-3 sm:px-4 py-2.5 border-b border-hairline-subtle bg-surface-card shrink-0">
        {{-- Left: Files Drawer Trigger + Active Document Badge & Title --}}
        <div class="flex items-center gap-2.5 min-w-0 flex-1">
            {{-- Files (N) Overlay Drawer Trigger --}}
            <button
                type="button"
                @click="toggleFilesDrawer()"
                :aria-expanded="filesDrawerOpen.toString()"
                aria-haspopup="true"
                class="reo-btn reo-btn-sm !px-2.5 shrink-0"
                :class="filesDrawerOpen ? 'reo-btn-primary' : 'reo-btn-secondary'"
                title="Browse all protocol files"
            >
                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 9.776c.112-.017.227-.026.344-.026h15.812c.117 0 .232.009.344.026m-16.5 0a2.25 2.25 0 0 0-1.883 2.542l.857 6a2.25 2.25 0 0 0 2.227 1.932H19.05a2.25 2.25 0 0 0 2.227-1.932l.857-6a2.25 2.25 0 0 0-1.883-2.542m-16.5 0V6A2.25 2.25 0 0 1 6 3.75h3.879a1.5 1.5 0 0 1 1.06.44l2.122 2.12a1.5 1.5 0 0 0 1.06.44H18A2.25 2.25 0 0 1 20.25 9v.776" />
                </svg>
                <span class="whitespace-nowrap">
                    Files (<span class="reo-tabular" x-text="filteredDocuments.length"></span>)
                </span>
                <svg
                    class="w-3.5 h-3.5 shrink-0 transition-transform duration-150"
                    :class="filesDrawerOpen ? 'rotate-180' : ''"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                </svg>
            </button>

            {{-- Active Document Badge + Readable Title --}}
            <div class="min-w-0 flex-1 flex items-center gap-2">
                <template x-if="activeDocument">
                    <div class="min-w-0 flex-1 flex items-center gap-2">
                        <span
                            class="reo-doc-badge shrink-0"
                            :class="badgeClassFor(activeDocument)"
                            x-text="(activeDocument.extension || 'file').toUpperCase()"
                        ></span>
                        <div class="min-w-0 flex-1">
                            <p
                                class="text-sm font-semibold text-ink truncate leading-tight"
                                :title="activeDocument.slot_label || activeDocument.original_filename"
                                x-text="activeDocument.slot_label || activeDocument.original_filename"
                            ></p>
                            <p
                                class="text-[11px] text-ink-muted truncate reo-tabular leading-tight mt-0.5"
                                :title="activeDocument.original_filename"
                            >
                                <span x-text="activeDocument.original_filename"></span>
                                <span> &middot; </span>
                                <span x-text="'v' + (activeDocument.version || 1)"></span>
                                <span> &middot; </span>
                                <span x-text="formatBytes(activeDocument.size_bytes)"></span>
                            </p>
                        </div>
                    </div>
                </template>
                <template x-if="!activeDocument">
                    <p class="text-sm font-medium text-ink-muted truncate">Select a document to preview</p>
                </template>
            </div>
        </div>

        {{-- Right: Primary Viewer Actions (Full View, New Tab, Download) --}}
        <div class="flex items-center gap-1.5 shrink-0" x-show="activeDocument" x-cloak>
            {{-- Full View / Exit Full View Button (Always crisp & clickable at top-right) --}}
            <button
                type="button"
                @click="toggleFullscreen()"
                class="reo-btn reo-btn-sm !px-2.5 shrink-0"
                :class="isFullscreen ? 'reo-btn-primary' : 'reo-btn-secondary'"
                :aria-label="isFullscreen ? 'Exit full view preview' : 'Open full view preview'"
                :title="isFullscreen ? 'Exit Full View (Esc)' : 'Open Full View'"
            >
                <svg x-show="!isFullscreen" class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                </svg>
                <svg x-show="isFullscreen" x-cloak class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 9V4.5M9 9H4.5M9 9 3.75 3.75M9 15v4.5M9 15H4.5M9 15l-5.25 5.25M15 9h4.5M15 9V4.5M15 9l5.25-5.25M15 15h4.5M15 15v4.5m0-4.5 5.25 5.25" />
                </svg>
                <span x-text="isFullscreen ? 'Exit Full View' : 'Full View'"></span>
            </button>

            {{-- Raw New-Tab Link ONLY for Browser-Renderable PDFs & Images (Never DOCX) --}}
            <template x-if="canOpenInNewTab">
                <a
                    :href="openUrl"
                    target="_blank"
                    rel="noopener"
                    class="reo-btn reo-btn-ghost reo-btn-sm !px-2 shrink-0"
                    title="Open raw file in new tab"
                    aria-label="Open raw file in new tab"
                >
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                    </svg>
                    <span x-show="isFullscreen" x-cloak class="hidden sm:inline">New Tab</span>
                </a>
            </template>

            {{-- Explicit Policy-Enforced Download Action --}}
            <template x-if="canDownload">
                <a
                    :href="downloadUrl"
                    :download="activeDocument?.original_filename || null"
                    class="reo-btn reo-btn-secondary reo-btn-sm !px-2.5 shrink-0"
                    title="Download document"
                    aria-label="Download document"
                >
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    <span x-show="isFullscreen" x-cloak class="hidden sm:inline">Download</span>
                </a>
            </template>

            <template x-if="!canDownload && activeDocument">
                <span class="reo-status reo-status-neutral px-2">View Only</span>
            </template>
        </div>
    </div>

    {{-- Row 2: Compact Document Stepper, Version Filter & Reader Controls (Single Crisp Row) --}}
    <div
        x-show="activeDocument || @js($showVersionFilter)"
        x-cloak
        class="flex flex-wrap items-center justify-between gap-1.5 px-3 sm:px-4 py-1.5 border-b border-hairline-subtle bg-surface-50 shrink-0"
    >
        {{-- Left: Prev/Next Doc Stepper + Version Filter + PDF Page Navigation --}}
        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            {{-- Prev Doc / Next Doc Quick Stepper --}}
            <div
                x-show="filteredDocuments.length > 1"
                x-cloak
                class="inline-flex items-center rounded-md bg-surface-muted p-0.5 shrink-0"
                role="group"
                aria-label="Step between protocol documents"
            >
                <button
                    type="button"
                    @click="prevDocument()"
                    :disabled="!hasPrevDocument"
                    class="reo-btn-icon !rounded !min-w-[30px] !min-h-[30px] !p-1"
                    aria-label="Previous document"
                    title="Previous document"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                </button>
                <span class="px-1 text-[11px] font-semibold text-ink-secondary reo-tabular whitespace-nowrap" title="Active document position">
                    <span x-text="activeDocumentIndex >= 0 ? (activeDocumentIndex + 1) : 0"></span>/<span x-text="filteredDocuments.length"></span>
                </span>
                <button
                    type="button"
                    @click="nextDocument()"
                    :disabled="!hasNextDocument"
                    class="reo-btn-icon !rounded !min-w-[30px] !min-h-[30px] !p-1"
                    aria-label="Next document"
                    title="Next document"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </button>
            </div>

            @if ($showVersionFilter)
                <div class="shrink-0">
                    <label class="sr-only" for="reo-doc-version-{{ $protocolId ?? 'viewer' }}">Filter by version</label>
                    <select
                        id="reo-doc-version-{{ $protocolId ?? 'viewer' }}"
                        x-model="selectedVersion"
                        class="reo-select !w-auto !max-w-[148px] !min-h-[32px] !py-1 !pl-2 !pr-7 !text-xs !font-semibold !bg-surface-card"
                        aria-label="Filter protocol files by version"
                    >
                        <template x-for="opt in versionOptions" :key="opt.value">
                            <option :value="opt.value" x-text="opt.label"></option>
                        </template>
                    </select>
                </div>
            @endif

            {{-- PDF Page Navigation --}}
            <div
                class="flex items-center gap-0.5"
                x-show="activeDocument && !previewError && previewKind === 'pdf' && !fallbackIframe"
                x-cloak
            >
                <span class="hidden sm:inline-block w-px h-4 bg-hairline mx-0.5" aria-hidden="true"></span>

                <button
                    type="button"
                    @click="prevPage()"
                    :disabled="pdfPage <= 1"
                    class="reo-btn-icon !min-w-[30px] !min-h-[30px] !p-1 !rounded-md"
                    aria-label="Previous page"
                    title="Previous page"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                </button>

                <span class="px-1 text-xs font-semibold text-ink reo-tabular whitespace-nowrap" title="PDF page">
                    <span x-text="pdfPageCount > 0 ? pdfPage : '—'"></span>
                    <span class="text-ink-muted mx-0.5">/</span>
                    <span class="text-ink-muted" x-text="pdfPageCount > 0 ? pdfPageCount : '—'"></span>
                </span>

                <button
                    type="button"
                    @click="nextPage()"
                    :disabled="pdfPageCount === 0 || pdfPage >= pdfPageCount"
                    class="reo-btn-icon !min-w-[30px] !min-h-[30px] !p-1 !rounded-md"
                    aria-label="Next page"
                    title="Next page"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </button>

                <button
                    type="button"
                    @click="togglePdfViewMode()"
                    class="inline-flex items-center gap-1 min-h-[32px] px-2 rounded-md text-xs font-semibold text-ink-secondary hover:text-ink hover:bg-surface-muted transition-colors duration-150"
                    :title="pdfViewMode === 'continuous' ? 'Switch to Single Page view' : 'Switch to Continuous scroll'"
                    :aria-label="pdfViewMode === 'continuous' ? 'Continuous scroll mode (click for single page)' : 'Single page mode (click for continuous scroll)'"
                >
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 6.878V6a2.25 2.25 0 0 1 2.25-2.25h7.5A2.25 2.25 0 0 1 18 6v.878m-12 0c.235-.083.487-.128.75-.128h10.5c.263 0 .515.045.75.128m-12 0A2.25 2.25 0 0 0 4.5 9v.878m13.5-3A2.25 2.25 0 0 1 19.5 9v.878m0 0a2.246 2.246 0 0 0-.75-.128H5.25c-.263 0-.515.045-.75.128m15 0A2.25 2.25 0 0 1 21 12v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6c0-.98.626-1.813 1.5-2.122" />
                    </svg>
                    <span x-show="isFullscreen" x-cloak class="hidden sm:inline" x-text="pdfViewMode === 'continuous' ? 'Continuous' : 'Single Page'"></span>
                </button>
            </div>

            {{-- Format indicator for Image / DOCX --}}
            <span
                x-show="activeDocument && !previewError && previewKind === 'image'"
                x-cloak
                class="text-xs font-semibold text-ink-muted px-1"
            >Image Preview</span>
            <span
                x-show="activeDocument && !previewError && previewKind === 'docx' && !fallbackIframe"
                x-cloak
                class="text-xs font-semibold text-ink-muted px-1"
            >Word Preview</span>
        </div>

        {{-- Right: Zoom & Fit Width Controls (PDF & Image) --}}
        <div
            class="flex items-center gap-1 shrink-0"
            x-show="activeDocument && !previewError && ((previewKind === 'pdf' && !fallbackIframe) || previewKind === 'image')"
            x-cloak
        >
            <button
                type="button"
                @click="fitWidth()"
                class="min-h-[32px] px-2 rounded-md text-xs font-semibold transition-colors duration-150 whitespace-nowrap"
                :class="fitMode === 'width' ? 'bg-crimson-50 text-crimson' : 'text-ink-secondary hover:text-ink hover:bg-surface-muted'"
                title="Fit page width"
            >
                Fit Width
            </button>

            <div class="inline-flex items-center rounded-md bg-surface-muted p-0.5">
                <button
                    type="button"
                    @click="zoomOut()"
                    class="reo-btn-icon !rounded !min-w-[30px] !min-h-[30px] !p-1"
                    aria-label="Zoom out"
                    title="Zoom out"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14" />
                    </svg>
                </button>

                <button
                    type="button"
                    @click="setZoom(100)"
                    class="min-w-[40px] px-1 text-xs font-semibold reo-tabular transition-colors duration-150"
                    :class="fitMode === 'actual' && zoom === 100 ? 'text-crimson' : 'text-ink-secondary hover:text-ink'"
                    title="Actual size (100%)"
                    x-text="fitMode === 'width' ? '100%' : zoom + '%'"
                ></button>

                <button
                    type="button"
                    @click="zoomIn()"
                    class="reo-btn-icon !rounded !min-w-[30px] !min-h-[30px] !p-1"
                    aria-label="Zoom in"
                    title="Zoom in"
                >
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m7-7H5" />
                    </svg>
                </button>
            </div>

            {{-- Quick Image Presets (150% / 200%) --}}
            <template x-if="previewKind === 'image'">
                <div class="hidden sm:inline-flex items-center gap-0.5 ml-0.5">
                    <button
                        type="button"
                        @click="setZoom(150)"
                        class="min-h-[30px] px-2 rounded-md text-xs font-semibold reo-tabular transition-colors duration-150"
                        :class="fitMode === 'actual' && zoom === 150 ? 'bg-crimson-50 text-crimson' : 'text-ink-secondary hover:text-ink hover:bg-surface-muted'"
                    >150%</button>
                    <button
                        type="button"
                        @click="setZoom(200)"
                        class="min-h-[30px] px-2 rounded-md text-xs font-semibold reo-tabular transition-colors duration-150"
                        :class="fitMode === 'actual' && zoom === 200 ? 'bg-crimson-50 text-crimson' : 'text-ink-secondary hover:text-ink hover:bg-surface-muted'"
                    >200%</button>
                </div>
            </template>
        </div>
    </div>

    {{-- Full-Width Single-Canvas Preview Stage (Eliminates 3-Nested-Scrollbar Trap) --}}
    <div class="relative flex-1 min-h-0 flex flex-col bg-surface-50">
        {{-- Floating Files Drawer Overlay (Opens on Demand, Closes Automatically on Select) --}}
        <div
            x-show="filesDrawerOpen"
            x-cloak
            class="absolute inset-0 z-30 flex"
            role="dialog"
            aria-label="Protocol files selector"
        >
            <div
                x-show="filesDrawerOpen"
                x-transition:enter="transition-[opacity,transform] duration-180 reo-ease-out"
                x-transition:enter-start="opacity-0 -translate-x-3"
                x-transition:enter-end="opacity-100 translate-x-0"
                x-transition:leave="transition-[opacity,transform] duration-140 ease-in"
                x-transition:leave-start="opacity-100 translate-x-0"
                x-transition:leave-end="opacity-0 -translate-x-3"
                class="w-full sm:w-80 max-w-full h-full bg-surface-card border-r border-hairline shadow-ledger-overlay flex flex-col min-h-0"
            >
                <div class="px-3.5 py-2.5 border-b border-hairline-subtle bg-surface-50 flex items-center justify-between gap-2 shrink-0">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-wider text-ink-secondary">Protocol Files</p>
                        <p class="text-[11px] text-ink-muted reo-tabular" x-text="filteredDocuments.length + ' file(s) matching filter'"></p>
                    </div>
                    <button
                        type="button"
                        @click="filesDrawerOpen = false"
                        class="reo-btn-icon !min-w-[34px] !min-h-[34px] shrink-0"
                        aria-label="Close files drawer"
                        title="Close files list"
                    >
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto overscroll-contain p-2 space-y-3">
                    <template x-if="groupedDocuments.length === 0">
                        <div class="p-6 text-center text-xs text-ink-muted">
                            No documents available for the selected version filter.
                        </div>
                    </template>

                    <template x-for="group in groupedDocuments" :key="group.key">
                        <div class="space-y-1">
                            <div class="px-2 py-1 flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-ink-muted" x-text="group.label"></span>
                                <span class="text-[11px] font-semibold text-ink-subtle reo-tabular" x-text="group.items.length"></span>
                            </div>

                            <template x-for="doc in group.items" :key="doc.id">
                                <button
                                    type="button"
                                    @click="selectDocument(doc)"
                                    class="reo-doc-item"
                                    :class="activeDocument && String(activeDocument.id) === String(doc.id) ? 'reo-doc-item-active' : ''"
                                >
                                    <span
                                        class="reo-doc-badge shrink-0 mt-0.5"
                                        :class="badgeClassFor(doc)"
                                        x-text="(doc.extension || 'file').toUpperCase()"
                                    ></span>

                                    <div class="min-w-0 flex-1">
                                        <p
                                            class="text-xs font-semibold truncate"
                                            :class="activeDocument && String(activeDocument.id) === String(doc.id) ? 'text-crimson' : 'text-ink'"
                                            :title="doc.slot_label || doc.original_filename"
                                            x-text="doc.slot_label || doc.original_filename"
                                        ></p>
                                        <p
                                            class="text-xs text-ink-muted truncate mt-0.5"
                                            :title="doc.original_filename"
                                            x-text="doc.original_filename"
                                        ></p>
                                        <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-ink-muted reo-tabular">
                                            <span x-text="'v' + (doc.version || 1)"></span>
                                            <span x-text="formatBytes(doc.size_bytes)"></span>
                                            <span
                                                x-show="doc.revision_status === 'draft'"
                                                class="font-bold uppercase tracking-wider text-status-triage"
                                            >Draft</span>
                                            <span
                                                x-show="Array.isArray(doc.remarks) && doc.remarks.length > 0"
                                                class="font-bold uppercase tracking-wider text-status-action"
                                                x-text="(doc.remarks?.length || 0) + ' remark' + ((doc.remarks?.length || 0) === 1 ? '' : 's')"
                                            ></span>
                                        </div>
                                    </div>
                                </button>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Click-Outside Scrim --}}
            <button
                type="button"
                @click="filesDrawerOpen = false"
                class="hidden sm:block flex-1 bg-[#1a0505]/20 cursor-pointer"
                aria-label="Close files drawer"
            ></button>
        </div>

        {{-- Loading Overlay (Positioned Above Scrollable Stage — Zero Layout Shift) --}}
        <div
            x-show="loadingPreview"
            x-cloak
            x-transition:enter="transition-opacity duration-150"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="absolute inset-0 z-20 flex items-center justify-center bg-[#ece8e5]/90"
        >
            <div class="inline-flex items-center gap-2.5 rounded-xl bg-surface-card px-4 py-2.5 text-sm font-medium text-ink-secondary shadow-ledger-sm">
                <span class="reo-spinner text-crimson" aria-hidden="true"></span>
                <span>Rendering document preview...</span>
            </div>
        </div>

        <div x-ref="viewerStage" class="reo-doc-stage flex flex-col">
            {{-- Preview Error Banner --}}
            <template x-if="previewError">
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center max-w-md mx-auto">
                    <p class="text-sm font-semibold text-ink" x-text="previewError"></p>
                    <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                        <button type="button" @click="retryPreview()" class="reo-btn reo-btn-secondary reo-btn-sm">
                            Retry Preview
                        </button>
                        <template x-if="canDownload">
                            <a :href="downloadUrl" :download="activeDocument?.original_filename || null" class="reo-btn reo-btn-primary reo-btn-sm">
                                Download Document
                            </a>
                        </template>
                    </div>
                    <button
                        type="button"
                        @click="reportViewerError()"
                        class="mt-3 text-xs font-medium text-ink-muted hover:text-crimson underline underline-offset-2 transition-colors duration-150"
                    >
                        Report viewer error to Super Admin
                    </button>
                </div>
            </template>

            {{-- Bundled PDF.js HiDPI Canvas Container --}}
            <div
                x-show="!previewError && previewKind === 'pdf' && !fallbackIframe"
                x-ref="pdfPages"
                class="reo-pdf-pages"
            ></div>

            {{-- Bundled DOCX Preview Container --}}
            <div
                x-show="!previewError && previewKind === 'docx' && !fallbackIframe"
                class="reo-docx-host"
            >
                <div x-ref="docxStyles" aria-hidden="true"></div>
                <div x-ref="docxContainer"></div>
            </div>

            {{-- Legacy Office Online Embed OR Emergency CORS PDF Fallback Iframe --}}
            <template x-if="!previewError && (previewKind === 'office' || ((previewKind === 'pdf' || previewKind === 'docx') && fallbackIframe))">
                <iframe
                    :key="activeDocument?.id + '-' + iframeSrc"
                    :src="iframeSrc"
                    title="Protocol document preview"
                    class="w-full flex-1 min-h-[460px] border-0 bg-white"
                    x-on:load="onFrameLoaded()"
                    x-on:error="onFrameError()"
                ></iframe>
            </template>

            {{-- Responsive Image Canvas --}}
            <template x-if="!previewError && previewKind === 'image'">
                <div class="flex-1 p-3 sm:p-5 flex items-start justify-center min-h-full">
                    <img
                        :src="activeDocument?.preview_url || activeDocument?.url"
                        :alt="activeDocument?.original_filename || 'Document preview'"
                        :style="fitMode === 'width' ? 'max-width: 100%; height: auto;' : 'width: ' + zoom + '%; max-width: none; height: auto;'"
                        class="block mx-auto bg-white rounded shadow-ledger-sm"
                        x-init="if ($el.complete && $el.naturalWidth > 0) onFrameLoaded()"
                        x-on:load="onFrameLoaded()"
                        x-on:error="onFrameError()"
                    >
                </div>
            </template>

            {{-- Non-Embeddable Legacy Binary (.doc / .xls / etc.) Fallback --}}
            <template x-if="!previewError && previewKind === 'download_fallback'">
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center max-w-md mx-auto">
                    <span
                        class="reo-doc-badge mb-3"
                        :class="badgeClassFor(activeDocument)"
                        x-text="(activeExtension || 'FILE').toUpperCase()"
                    ></span>
                    <h3 class="font-heading text-base font-bold text-ink break-words" x-text="activeDocument?.original_filename"></h3>
                    <p class="mt-1.5 text-sm text-ink-muted leading-relaxed">
                        Inline browser preview is not supported for this legacy binary format. Download a copy to inspect it in its native application.
                    </p>
                    <template x-if="canDownload">
                        <a :href="downloadUrl" target="_blank" rel="noopener" class="reo-btn reo-btn-primary mt-5">
                            Download File
                        </a>
                    </template>
                    <template x-if="!canDownload">
                        <p class="mt-4 text-xs font-semibold uppercase tracking-wider text-status-action">
                            Downloading is restricted for this document requirement.
                        </p>
                    </template>
                </div>
            </template>

            {{-- Empty State --}}
            <template x-if="previewKind === 'empty'">
                <div class="flex-1 flex flex-col items-center justify-center p-8 text-center">
                    <p class="text-sm font-semibold text-ink">No document selected</p>
                    <p class="mt-1 text-xs text-ink-muted">Open the Files selector above to choose a protocol document.</p>
                </div>
            </template>
        </div>
    </div>
</div>
