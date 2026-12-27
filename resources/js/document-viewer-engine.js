/**
 * REO Bundled Document Viewer Engine
 * - PDF.js using plain `.js` worker (`/vendor/pdfjs/pdf.worker.min.js`) so Herd, Nginx,
 *   Apache, LiteSpeed, and Android WebView always serve it as `application/javascript`.
 * - DOCX in-browser rendering via `docx-preview` (works on local private disk & R2).
 * - HiDPI canvas scaling, Fit Width default, Continuous / Single page modes, ResizeObserver auto-refit.
 */
const MAX_CACHE_ENTRIES = 6;
const MAX_CACHEABLE_BYTES = 20 * 1024 * 1024; // 20 MB cap per cached file
const CSS_UNITS = 96 / 72; // Standard PDF 72pt -> 96px conversion
const PDF_WORKER_PUBLIC_PATH = '/vendor/pdfjs/pdf.worker.min.js';
const WORKER_READY_TIMEOUT_MS = 4000;

const binaryCache = new Map();
let pdfJsPromise = null;
let docxPreviewPromise = null;
let jsZipPromise = null;

const BARE_AMPERSAND_REGEX = /&(?!(?:amp|lt|gt|quot|apos|#\d+|#x[0-9a-fA-F]+);)/g;
const XML_PARSE_ERROR_REGEX = /xmlParseEntityRef|parsererror|entity\s*ref|not\s+well-formed|xml\s+parse|unexpected\s+token.*xml/i;

function isSameOriginUrl(rawUrl) {
    try {
        const parsed = new URL(rawUrl, window.location.origin);
        return parsed.origin === window.location.origin;
    } catch {
        return true;
    }
}

export function resolvePdfWorkerUrl() {
    try {
        return new URL(PDF_WORKER_PUBLIC_PATH, window.location.origin).href;
    } catch {
        return PDF_WORKER_PUBLIC_PATH;
    }
}

/**
 * Boot an ES module Web Worker from the plain `.js` worker path and wait for
 * PDF.js's initial `ready` handshake. Returns `null` on failure so callers fall
 * back cleanly to `GlobalWorkerOptions.workerSrc`.
 */
async function createModuleWorkerPort(workerUrl, signal) {
    if (typeof Worker !== 'function' || signal?.aborted) {
        return null;
    }

    return new Promise((resolve) => {
        let worker = null;
        let settled = false;
        let timerId = null;

        const cleanup = (terminate) => {
            if (timerId !== null) {
                window.clearTimeout(timerId);
                timerId = null;
            }
            if (worker) {
                worker.removeEventListener('message', onMessage);
                worker.removeEventListener('error', onError);
                worker.removeEventListener('messageerror', onError);
                if (terminate) {
                    try {
                        worker.terminate();
                    } catch {
                        // Ignore termination errors
                    }
                }
            }
            if (signal) {
                signal.removeEventListener('abort', onAbort);
            }
        };

        const finish = (result) => {
            if (settled) return;
            settled = true;
            cleanup(result === null);
            resolve(result);
        };

        const onMessage = (event) => {
            const payload = event?.data;
            if (payload && (payload.action === 'ready' || payload.sourceName === 'worker')) {
                finish(worker);
            }
        };

        const onError = () => {
            finish(null);
        };

        const onAbort = () => {
            finish(null);
        };

        try {
            worker = new Worker(workerUrl, { type: 'module' });
            worker.addEventListener('message', onMessage);
            worker.addEventListener('error', onError);
            worker.addEventListener('messageerror', onError);
            if (signal) {
                signal.addEventListener('abort', onAbort, { once: true });
            }
            timerId = window.setTimeout(() => finish(null), WORKER_READY_TIMEOUT_MS);
        } catch {
            finish(null);
        }
    });
}

export async function loadPdfJs() {
    if (!pdfJsPromise) {
        pdfJsPromise = import('pdfjs-dist').then((mod) => {
            const lib = mod.getDocument ? mod : mod.default || mod;
            const workerUrl = resolvePdfWorkerUrl();
            if (lib.GlobalWorkerOptions) {
                lib.GlobalWorkerOptions.workerSrc = workerUrl;
            }
            return lib;
        });
    }
    return pdfJsPromise;
}

export async function loadDocxPreview() {
    if (!docxPreviewPromise) {
        docxPreviewPromise = import('docx-preview');
    }
    return docxPreviewPromise;
}

export async function loadJsZip() {
    if (!jsZipPromise) {
        jsZipPromise = import('jszip').then((mod) => mod.default || mod);
    }
    return jsZipPromise;
}

/**
 * Escapes bare `&` characters in OOXML strings without double-escaping valid XML entities.
 */
export function sanitizeDocxXml(xml) {
    if (typeof xml !== 'string' || !xml.includes('&')) {
        return xml;
    }
    return xml.replace(BARE_AMPERSAND_REGEX, '&amp;');
}

/**
 * Unzips a `.docx` ArrayBuffer in memory, escapes any bare `&` inside `word/*.xml`,
 * and re-packs it so slightly malformed Word documents still preview cleanly.
 */
export async function sanitizeDocxBuffer(buffer) {
    const JSZip = await loadJsZip();
    const zip = await JSZip.loadAsync(buffer);
    let modified = false;

    const entries = Object.keys(zip.files).filter(
        (name) => !zip.files[name].dir && /^word\/.+\.xml$/i.test(name),
    );

    for (const name of entries) {
        const originalXml = await zip.files[name].async('string');
        const sanitizedXml = sanitizeDocxXml(originalXml);
        if (sanitizedXml !== originalXml) {
            zip.file(name, sanitizedXml);
            modified = true;
        }
    }

    if (!modified) {
        return null;
    }

    return zip.generateAsync({ type: 'arraybuffer', compression: 'DEFLATE' });
}

function getCachedBuffer(url) {
    if (!binaryCache.has(url)) return null;
    const cached = binaryCache.get(url);
    // Refresh LRU position
    binaryCache.delete(url);
    binaryCache.set(url, cached);
    // Always return a copy so PDF.js worker transfer never detaches cached memory
    return cached.slice(0);
}

function setCachedBuffer(url, buffer) {
    if (!buffer || buffer.byteLength === 0 || buffer.byteLength > MAX_CACHEABLE_BYTES) {
        return;
    }
    if (binaryCache.has(url)) {
        binaryCache.delete(url);
    }
    binaryCache.set(url, buffer.slice(0));
    while (binaryCache.size > MAX_CACHE_ENTRIES) {
        const oldestKey = binaryCache.keys().next().value;
        binaryCache.delete(oldestKey);
    }
}

/**
 * Fetch binary document bytes cleanly:
 * - Sends session cookies on same-origin URLs (`credentials: 'same-origin'`)
 * - Avoids `X-Requested-With: XMLHttpRequest` & `Accept: application/json` so Laravel's
 *   `$request->expectsJson()` stays false and streams raw file bytes instead of JSON metadata.
 * - Handles JSON metadata redirect responses gracefully if encountered.
 */
export async function fetchDocumentBytes(url, signal) {
    if (!url) {
        throw new Error('Missing document preview URL.');
    }

    const cached = getCachedBuffer(url);
    if (cached) {
        return cached;
    }

    const sameOrigin = isSameOriginUrl(url);
    const response = await fetch(url, {
        method: 'GET',
        credentials: sameOrigin ? 'same-origin' : 'omit',
        redirect: 'follow',
        signal,
        headers: {
            Accept: 'application/pdf, application/vnd.openxmlformats-officedocument.wordprocessingml.document, application/octet-stream, */*;q=0.1',
        },
    });

    if (!response.ok) {
        const err = new Error(`Document request failed (HTTP ${response.status}).`);
        err.status = response.status;
        throw err;
    }

    const contentType = String(response.headers.get('content-type') || '').toLowerCase();
    if (contentType.includes('application/json')) {
        const meta = await response.json();
        if (meta && typeof meta.url === 'string' && meta.url !== url) {
            return fetchDocumentBytes(meta.url, signal);
        }
        throw new Error('Unexpected metadata response instead of document file.');
    }

    if (contentType.includes('text/html')) {
        throw new Error('Unable to load document preview. Your session may have expired or access is restricted.');
    }

    const buffer = await response.arrayBuffer();
    if (!buffer || buffer.byteLength === 0) {
        throw new Error('The requested document is empty.');
    }

    setCachedBuffer(url, buffer);
    return buffer;
}

/**
 * Stateful PDF.js canvas renderer bound to a stage scroll container & pages wrapper.
 */
export class ReoPdfRenderer {
    constructor(options = {}) {
        this.onPageChange = typeof options.onPageChange === 'function' ? options.onPageChange : () => {};
        this.onLoaded = typeof options.onLoaded === 'function' ? options.onLoaded : () => {};
        this.pdfDoc = null;
        this.loadingTask = null;
        this.pdfWorker = null;
        this.workerPort = null;
        this.loadedUrl = null;
        this.numPages = 0;
        this.currentPage = 1;
        this.viewMode = 'continuous'; // 'continuous' | 'single'
        this.fitMode = 'width'; // 'width' | 'actual'
        this.zoom = 100;
        this.stageEl = null;
        this.pagesEl = null;
        this.renderTasks = new Map();
        this.renderedPages = new Set();
        this.renderingPages = new Set();
        this.pageObserver = null;
        this.activePageObserver = null;
        this.renderEpoch = 0;
        this.basePageSize = { width: 612, height: 792 };
    }

    attachElements(stageEl, pagesEl) {
        this.stageEl = stageEl || null;
        this.pagesEl = pagesEl || null;
    }

    cancelAllPageRenders() {
        this.renderEpoch += 1;
        for (const task of this.renderTasks.values()) {
            try {
                task.cancel();
            } catch {
                // Ignore already-completed tasks
            }
        }
        this.renderTasks.clear();
        this.renderedPages.clear();
        this.renderingPages.clear();
        this._disconnectObservers();
    }

    _disconnectObservers() {
        if (this.pageObserver) {
            this.pageObserver.disconnect();
            this.pageObserver = null;
        }
        if (this.activePageObserver) {
            this.activePageObserver.disconnect();
            this.activePageObserver = null;
        }
    }

    _teardownWorker() {
        if (this.pdfWorker) {
            try {
                this.pdfWorker.destroy();
            } catch {
                // Ignore worker cleanup errors
            }
            this.pdfWorker = null;
        }
        if (this.workerPort) {
            try {
                this.workerPort.terminate();
            } catch {
                // Ignore worker termination errors
            }
            this.workerPort = null;
        }
    }

    async destroyDocument() {
        this.cancelAllPageRenders();
        if (this.loadingTask) {
            try {
                await this.loadingTask.destroy();
            } catch {
                // Ignore cancel errors
            }
            this.loadingTask = null;
        }
        if (this.pdfDoc) {
            try {
                await this.pdfDoc.destroy();
            } catch {
                // Ignore cleanup errors
            }
            this.pdfDoc = null;
        }
        this._teardownWorker();
        this.loadedUrl = null;
        this.numPages = 0;
        this.currentPage = 1;
        if (this.pagesEl) {
            this.pagesEl.innerHTML = '';
        }
    }

    async load(url, signal, state = {}) {
        await this.destroyDocument();

        const workerUrl = resolvePdfWorkerUrl();
        const [pdfjsLib, buffer, port] = await Promise.all([
            loadPdfJs(),
            fetchDocumentBytes(url, signal),
            createModuleWorkerPort(workerUrl, signal),
        ]);

        if (signal?.aborted) {
            if (port) {
                try {
                    port.terminate();
                } catch {
                    // Ignore
                }
            }
            return null;
        }

        if (pdfjsLib.GlobalWorkerOptions) {
            pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;
        }

        let pdfDoc = null;
        if (port && typeof pdfjsLib.PDFWorker === 'function') {
            try {
                const pdfWorker = new pdfjsLib.PDFWorker({ port });
                this.workerPort = port;
                this.pdfWorker = pdfWorker;
                this.loadingTask = pdfjsLib.getDocument({
                    data: new Uint8Array(buffer.slice(0)),
                    worker: pdfWorker,
                    isEvalSupported: false,
                    useSystemFonts: true,
                });
                pdfDoc = await this.loadingTask.promise;
            } catch (portErr) {
                if (signal?.aborted) {
                    this._teardownWorker();
                    return null;
                }
                this._teardownWorker();
                // Fallback to GlobalWorkerOptions.workerSrc if custom workerPort failed
                this.loadingTask = pdfjsLib.getDocument({
                    data: new Uint8Array(buffer.slice(0)),
                    isEvalSupported: false,
                    useSystemFonts: true,
                });
                pdfDoc = await this.loadingTask.promise;
            }
        } else {
            if (port) {
                try {
                    port.terminate();
                } catch {
                    // Ignore
                }
            }
            this.loadingTask = pdfjsLib.getDocument({
                data: new Uint8Array(buffer),
                isEvalSupported: false,
                useSystemFonts: true,
            });
            pdfDoc = await this.loadingTask.promise;
        }

        if (signal?.aborted) {
            await pdfDoc.destroy();
            this._teardownWorker();
            return null;
        }

        this.pdfDoc = pdfDoc;
        this.loadedUrl = url;
        this.numPages = pdfDoc.numPages || 0;
        this.currentPage = Math.min(Math.max(1, Number(state.currentPage) || 1), Math.max(1, this.numPages));
        this.viewMode = state.viewMode === 'single' ? 'single' : 'continuous';
        this.fitMode = state.fitMode === 'actual' ? 'actual' : 'width';
        this.zoom = Number(state.zoom) || 100;

        if (this.numPages > 0) {
            const firstPage = await pdfDoc.getPage(1);
            const baseVp = firstPage.getViewport({ scale: 1 });
            this.basePageSize = { width: baseVp.width, height: baseVp.height };
        }

        this.onLoaded({ numPages: this.numPages, currentPage: this.currentPage });
        await this.render();
        return { numPages: this.numPages, currentPage: this.currentPage };
    }

    computeAvailableWidth() {
        const stageWidth = this.stageEl?.clientWidth || 0;
        // Account for stage padding (24px mobile / 32px desktop) + vertical scrollbar safety buffer
        const horizontalPad = window.innerWidth < 640 ? 28 : 48;
        return stageWidth > 120 ? Math.max(240, stageWidth - horizontalPad) : 640;
    }

    computeScale(pageBaseWidth) {
        const baseWidth = Math.max(100, pageBaseWidth || this.basePageSize.width || 612);
        if (this.fitMode === 'width') {
            const availableWidth = this.computeAvailableWidth();
            const computed = availableWidth / baseWidth;
            return Math.min(Math.max(computed, 0.3), 3.5);
        }
        return Math.min(Math.max((this.zoom / 100) * CSS_UNITS, 0.35), 4.0);
    }

    async refit(options = {}) {
        if (!this.pdfDoc || !this.pagesEl || !this.stageEl) return;
        await this.render({
            fitMode: options.fitMode || this.fitMode,
            zoom: typeof options.zoom === 'number' ? options.zoom : this.zoom,
            viewMode: options.viewMode || this.viewMode,
            currentPage: typeof options.currentPage === 'number' ? options.currentPage : this.currentPage,
        });
    }

    async render(options = {}) {
        if (!this.pdfDoc || !this.pagesEl) return;

        if (options.viewMode) this.viewMode = options.viewMode;
        if (options.fitMode) this.fitMode = options.fitMode;
        if (typeof options.zoom === 'number') this.zoom = options.zoom;
        if (typeof options.currentPage === 'number') {
            this.currentPage = Math.min(Math.max(1, options.currentPage), Math.max(1, this.numPages));
        }

        this.cancelAllPageRenders();
        const epoch = this.renderEpoch;
        this.pagesEl.innerHTML = '';
        this.pagesEl.classList.toggle('reo-pdf-fit-width', this.fitMode === 'width');

        if (this.numPages <= 0) return;

        if (this.viewMode === 'single') {
            const card = this._createPageSlot(this.currentPage);
            this.pagesEl.appendChild(card);
            await this._renderPageIntoSlot(this.currentPage, card, epoch);
            if (this.stageEl) {
                this.stageEl.scrollTop = 0;
            }
            return;
        }

        // Continuous multi-page mode with lazy IntersectionObserver rendering
        const fragment = document.createDocumentFragment();
        const slots = new Map();
        for (let pageNum = 1; pageNum <= this.numPages; pageNum += 1) {
            const slot = this._createPageSlot(pageNum);
            slots.set(pageNum, slot);
            fragment.appendChild(slot);
        }
        this.pagesEl.appendChild(fragment);

        // Render initial page (and page 2 if present) immediately for instant first paint
        const immediatePages = [this.currentPage];
        if (this.currentPage + 1 <= this.numPages) immediatePages.push(this.currentPage + 1);
        if (this.currentPage - 1 >= 1) immediatePages.push(this.currentPage - 1);

        if ('IntersectionObserver' in window && this.stageEl) {
            this.pageObserver = new IntersectionObserver(
                (entries) => {
                    if (epoch !== this.renderEpoch) return;
                    for (const entry of entries) {
                        if (!entry.isIntersecting) continue;
                        const num = Number(entry.target.dataset.pageNumber);
                        if (num && !this.renderedPages.has(num) && !this.renderingPages.has(num)) {
                            this._renderPageIntoSlot(num, entry.target, epoch);
                        }
                    }
                },
                {
                    root: this.stageEl,
                    rootMargin: '420px 0px',
                    threshold: 0.01,
                },
            );

            this.activePageObserver = new IntersectionObserver(
                (entries) => {
                    if (epoch !== this.renderEpoch) return;
                    let bestPage = null;
                    let bestRatio = 0;
                    for (const entry of entries) {
                        if (entry.isIntersecting && entry.intersectionRatio > bestRatio) {
                            bestRatio = entry.intersectionRatio;
                            bestPage = Number(entry.target.dataset.pageNumber);
                        }
                    }
                    if (bestPage && bestPage !== this.currentPage) {
                        this.currentPage = bestPage;
                        this.onPageChange(bestPage);
                    }
                },
                {
                    root: this.stageEl,
                    threshold: [0.25, 0.55, 0.8],
                },
            );

            for (const slot of slots.values()) {
                this.pageObserver.observe(slot);
                this.activePageObserver.observe(slot);
            }
        }

        for (const pageNum of immediatePages) {
            const slot = slots.get(pageNum);
            if (slot) {
                await this._renderPageIntoSlot(pageNum, slot, epoch);
            }
        }

        // If IntersectionObserver is unavailable, render remaining pages sequentially
        if (!this.pageObserver) {
            for (let pageNum = 1; pageNum <= this.numPages; pageNum += 1) {
                if (epoch !== this.renderEpoch) return;
                const slot = slots.get(pageNum);
                if (slot && !this.renderedPages.has(pageNum)) {
                    await this._renderPageIntoSlot(pageNum, slot, epoch);
                }
            }
        }
    }

    _createPageSlot(pageNum) {
        const scale = this.computeScale(this.basePageSize.width);
        const maxWidth = this.fitMode === 'width' ? this.computeAvailableWidth() : Infinity;
        const estWidth = Math.min(maxWidth, Math.max(200, Math.floor(this.basePageSize.width * scale)));
        const estHeight = Math.max(260, Math.floor(this.basePageSize.height * (estWidth / Math.max(100, this.basePageSize.width))));

        const card = document.createElement('div');
        card.className = 'reo-pdf-page-card';
        card.dataset.pageNumber = String(pageNum);
        card.style.width = `${estWidth}px`;
        card.style.maxWidth = this.fitMode === 'width' ? '100%' : 'none';
        card.style.minHeight = `${estHeight}px`;

        const canvas = document.createElement('canvas');
        canvas.setAttribute('aria-label', `Page ${pageNum} of ${this.numPages}`);
        card.appendChild(canvas);

        if (this.numPages > 1) {
            const pill = document.createElement('span');
            pill.className = 'reo-pdf-page-pill';
            pill.textContent = `${pageNum} / ${this.numPages}`;
            card.appendChild(pill);
        }

        return card;
    }

    async _renderPageIntoSlot(pageNum, slotEl, epoch) {
        if (!this.pdfDoc || epoch !== this.renderEpoch) return;
        if (this.renderedPages.has(pageNum) || this.renderingPages.has(pageNum)) return;

        this.renderingPages.add(pageNum);
        try {
            const page = await this.pdfDoc.getPage(pageNum);
            if (epoch !== this.renderEpoch) return;

            const baseViewport = page.getViewport({ scale: 1 });
            let scale = this.computeScale(baseViewport.width);
            if (this.fitMode === 'width') {
                const maxWidth = this.computeAvailableWidth();
                if (baseViewport.width * scale > maxWidth) {
                    scale = Math.max(0.25, maxWidth / baseViewport.width);
                }
            }
            const viewport = page.getViewport({ scale });
            const dpr = Math.min(window.devicePixelRatio || 1, 2.5);

            const cssWidth = Math.floor(viewport.width);
            const cssHeight = Math.floor(viewport.height);

            slotEl.style.width = `${cssWidth}px`;
            slotEl.style.maxWidth = this.fitMode === 'width' ? '100%' : 'none';
            slotEl.style.minHeight = `${cssHeight}px`;

            const canvas = slotEl.querySelector('canvas');
            if (!canvas) return;

            canvas.width = Math.max(1, Math.floor(viewport.width * dpr));
            canvas.height = Math.max(1, Math.floor(viewport.height * dpr));
            canvas.style.width = `${cssWidth}px`;
            canvas.style.maxWidth = this.fitMode === 'width' ? '100%' : 'none';
            canvas.style.height = `${cssHeight}px`;

            const ctx = canvas.getContext('2d', { alpha: false });
            if (!ctx) return;

            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);

            const renderTask = page.render({
                canvasContext: ctx,
                viewport,
                transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined,
            });

            this.renderTasks.set(pageNum, renderTask);
            await renderTask.promise;
            this.renderTasks.delete(pageNum);

            if (epoch === this.renderEpoch) {
                this.renderedPages.add(pageNum);
            }
        } catch (err) {
            if (err?.name !== 'RenderingCancelledException') {
                // Keep page slot intact without crashing the rest of the document
                console.warn('[REO PDF Viewer] Page render warning:', err);
            }
        } finally {
            this.renderingPages.delete(pageNum);
        }
    }

    async goToPage(pageNum) {
        if (!this.pdfDoc || this.numPages <= 0) return;
        const clamped = Math.min(Math.max(1, Number(pageNum) || 1), this.numPages);
        this.currentPage = clamped;
        this.onPageChange(clamped);

        if (this.viewMode === 'single') {
            await this.render({ currentPage: clamped });
            return;
        }

        const slot = this.pagesEl?.querySelector(`[data-page-number="${clamped}"]`);
        if (slot && this.stageEl) {
            slot.scrollIntoView({ behavior: 'smooth', block: 'start' });
            if (!this.renderedPages.has(clamped)) {
                await this._renderPageIntoSlot(clamped, slot, this.renderEpoch);
            }
        }
    }
}

/**
 * Renders a `.docx` file directly into a clean styled DOM container using `docx-preview`.
 * Includes an in-memory JSZip bare-`&` XML sanitizer fallback if `renderAsync` fails on XML parsing.
 */
export async function renderDocxDocument(url, bodyContainer, styleContainer, signal) {
    if (!bodyContainer) return;

    const [{ renderAsync }, buffer] = await Promise.all([
        loadDocxPreview(),
        fetchDocumentBytes(url, signal),
    ]);

    if (signal?.aborted) return;

    const renderOptions = {
        className: 'docx',
        inWrapper: true,
        hideWrapperOnPrint: false,
        ignoreWidth: false,
        ignoreHeight: false,
        ignoreFonts: false,
        breakPages: true,
        ignoreLastRenderedPageBreak: true,
        experimental: false,
        trimXmlDeclaration: true,
        useBase64URL: true,
        renderHeaders: true,
        renderFooters: true,
        renderFootnotes: true,
        renderEndnotes: true,
    };

    const clearContainers = () => {
        bodyContainer.innerHTML = '';
        if (styleContainer) {
            styleContainer.innerHTML = '';
        }
    };

    clearContainers();

    try {
        await renderAsync(buffer.slice(0), bodyContainer, styleContainer || undefined, renderOptions);
    } catch (err) {
        if (signal?.aborted) return;

        const message = String(err?.message || err || '');
        if (!XML_PARSE_ERROR_REGEX.test(message)) {
            throw err;
        }

        console.warn('[REO DOCX Viewer] XML parse error encountered; attempting in-memory XML sanitization fallback.', err);

        const sanitizedBuffer = await sanitizeDocxBuffer(buffer.slice(0));
        if (!sanitizedBuffer || signal?.aborted) {
            throw err;
        }

        clearContainers();
        await renderAsync(sanitizedBuffer, bodyContainer, styleContainer || undefined, renderOptions);
    }
}
