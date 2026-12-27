import './bootstrap';

import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import Chart from 'chart.js/auto';

import {
    connectionMonitor,
    fetchJsonWithCsrf,
    formatBytes,
    reoRevisionUploader,
    reoSubmissionWizard,
} from './offline-submission-engine';
import { ReoPdfRenderer, renderDocxDocument } from './document-viewer-engine';

/* ==========================================================================
   Chart.js Institutional Defaults (WMSU REO Warm Alabaster Palette)
   ========================================================================== */
export const reoChartPalette = Object.freeze({
    crimson: '#8B0000',
    crimsonSoft: 'rgba(139, 0, 0, 0.14)',
    blue: '#1d4ed8',
    emerald: '#047857',
    amber: '#b45309',
    indigo: '#4338ca',
    rose: '#be123c',
    muted: '#57534e',
    hairline: '#e6e1de',
    series: ['#8B0000', '#1d4ed8', '#047857', '#b45309', '#4338ca', '#57534e'],
});

Chart.defaults.font.family = "'DM Sans', 'Inter', ui-sans-serif, system-ui, sans-serif";
Chart.defaults.font.size = 12;
Chart.defaults.color = '#57534e';
Chart.defaults.borderColor = '#e6e1de';
Chart.defaults.plugins.tooltip.backgroundColor = '#1a0505';
Chart.defaults.plugins.tooltip.titleColor = '#ffffff';
Chart.defaults.plugins.tooltip.bodyColor = '#e8dfdf';
Chart.defaults.plugins.tooltip.padding = 10;
Chart.defaults.plugins.tooltip.cornerRadius = 8;

window.Chart = Chart;
window.reoChartPalette = reoChartPalette;

/* ==========================================================================
   Alpine.js Plugin Setup
   ========================================================================== */
Alpine.plugin(collapse);
window.Alpine = Alpine;

/* ==========================================================================
   1. Toast Stack (`window.reoToast(type, title, message, options)`)
   ========================================================================== */
let toastCounter = 0;
let lastToastSignature = '';
let lastToastTimestamp = 0;

Alpine.store('toasts', {
    items: [],
    push(type = 'info', title = '', message = '', options = {}) {
        const normalizedType = ['success', 'error', 'warning', 'info'].includes(type) ? type : 'info';
        const signature = `${normalizedType}|${title}|${message}`;
        const now = Date.now();
        if (signature === lastToastSignature && now - lastToastTimestamp < 900) {
            return null;
        }
        lastToastSignature = signature;
        lastToastTimestamp = now;

        const id = ++toastCounter;
        const durationMs = Number(options.durationMs ?? (normalizedType === 'error' ? 7000 : 5000));
        const toast = {
            id,
            type: normalizedType,
            title: String(title || ''),
            message: String(message || ''),
            durationMs,
            paused: false,
            _timer: null,
        };

        this.items.push(toast);
        if (this.items.length > 4) {
            const oldest = this.items.shift();
            if (oldest?._timer) window.clearTimeout(oldest._timer);
        }

        if (durationMs > 0) {
            toast._timer = window.setTimeout(() => this.dismiss(id), durationMs);
        }
        return id;
    },
    pause(id) {
        const toast = this.items.find((t) => t.id === id);
        if (toast && toast._timer) {
            window.clearTimeout(toast._timer);
            toast._timer = null;
            toast.paused = true;
        }
    },
    resume(id) {
        const toast = this.items.find((t) => t.id === id);
        if (toast && toast.paused && toast.durationMs > 0) {
            toast.paused = false;
            toast._timer = window.setTimeout(() => this.dismiss(id), 2500);
        }
    },
    dismiss(id) {
        const idx = this.items.findIndex((t) => t.id === id);
        if (idx >= 0) {
            const [removed] = this.items.splice(idx, 1);
            if (removed?._timer) window.clearTimeout(removed._timer);
        }
    },
    clear() {
        this.items.forEach((t) => {
            if (t._timer) window.clearTimeout(t._timer);
        });
        this.items = [];
    },
});

export function reoToast(type, title, message = '', options = {}) {
    return Alpine.store('toasts').push(type, title, message, options);
}
window.reoToast = reoToast;

window.addEventListener('reo-toast', (event) => {
    const detail = event.detail || {};
    reoToast(detail.type || 'info', detail.title || '', detail.message || '', detail);
});

/* ==========================================================================
   2. Slide-Over Drawer Manager (`$store.drawers`, `window.reoDrawer`, `reoDrawer`)
   ========================================================================== */
let previousFocusedEl = null;

Alpine.store('drawers', {
    active: null,
    payload: null,
    open(name, payload = null) {
        if (!name) return;
        previousFocusedEl = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        this.active = name;
        this.payload = payload;
        document.documentElement.classList.add('overflow-hidden');
        window.dispatchEvent(new CustomEvent('reo:drawer-opened', { detail: { name, payload } }));
    },
    close(name = null) {
        if (name && this.active !== name) return;
        const closedName = this.active;
        this.active = null;
        this.payload = null;
        document.documentElement.classList.remove('overflow-hidden');
        window.dispatchEvent(new CustomEvent('reo:drawer-closed', { detail: { name: closedName } }));
        if (previousFocusedEl && typeof previousFocusedEl.focus === 'function') {
            window.requestAnimationFrame(() => previousFocusedEl?.focus());
            previousFocusedEl = null;
        }
    },
    isOpen(name) {
        return this.active === name;
    },
    toggle(name, payload = null) {
        if (this.isOpen(name)) {
            this.close(name);
        } else {
            this.open(name, payload);
        }
    },
});

window.reoDrawer = {
    open: (name, payload = null) => Alpine.store('drawers').open(name, payload),
    close: (name = null) => Alpine.store('drawers').close(name),
    toggle: (name, payload = null) => Alpine.store('drawers').toggle(name, payload),
    isOpen: (name) => Alpine.store('drawers').isOpen(name),
};

export function reoDrawer(nameOrOpen = false) {
    const namedKey = typeof nameOrOpen === 'string' ? nameOrOpen : null;
    return {
        localOpen: typeof nameOrOpen === 'boolean' ? nameOrOpen : false,
        get isOpen() {
            return namedKey ? Alpine.store('drawers').isOpen(namedKey) : this.localOpen;
        },
        get payload() {
            return namedKey ? Alpine.store('drawers').payload : null;
        },
        open(payload = null) {
            if (namedKey) {
                Alpine.store('drawers').open(namedKey, payload);
            } else {
                this.localOpen = true;
            }
        },
        close() {
            if (namedKey) {
                Alpine.store('drawers').close(namedKey);
            } else {
                this.localOpen = false;
            }
        },
        toggle(payload = null) {
            if (this.isOpen) {
                this.close();
            } else {
                this.open(payload);
            }
        },
    };
}

/* ==========================================================================
   3. Accessible Confirm Dialog (`window.reoConfirm(options)`, `$store.confirm`)
   ========================================================================== */
let pendingConfirmResolve = null;

Alpine.store('confirm', {
    open: false,
    title: 'Confirm Action',
    message: '',
    confirmText: 'Confirm',
    cancelText: 'Cancel',
    variant: 'primary', // 'primary' | 'danger' | 'success'
    ask(options = {}) {
        if (pendingConfirmResolve) {
            pendingConfirmResolve(false);
            pendingConfirmResolve = null;
        }
        this.title = options.title || 'Confirm Action';
        this.message = options.message || 'Are you sure you want to proceed?';
        this.confirmText = options.confirmText || 'Confirm';
        this.cancelText = options.cancelText || 'Cancel';
        this.variant = ['primary', 'danger', 'success'].includes(options.variant) ? options.variant : 'primary';
        this.open = true;

        return new Promise((resolve) => {
            pendingConfirmResolve = resolve;
        });
    },
    accept() {
        this.open = false;
        const resolver = pendingConfirmResolve;
        pendingConfirmResolve = null;
        resolver?.(true);
    },
    cancel() {
        this.open = false;
        const resolver = pendingConfirmResolve;
        pendingConfirmResolve = null;
        resolver?.(false);
    },
});

export function reoConfirm(options = {}) {
    return Alpine.store('confirm').ask(options);
}
window.reoConfirm = reoConfirm;

/* ==========================================================================
   3B. Client Error Capture & Super Admin Error Report Modal (`POST /error-reports`)
   ========================================================================== */
const capturedClientErrors = [];

function recordClientError(entry) {
    if (!entry) return;
    capturedClientErrors.push({
        ...entry,
        at: new Date().toISOString(),
    });
    if (capturedClientErrors.length > 5) {
        capturedClientErrors.shift();
    }
    window.__REO_CLIENT_ERRORS__ = capturedClientErrors;
}

window.addEventListener('error', (event) => {
    const message = event?.message || event?.error?.message || '';
    if (!message) return;
    recordClientError({
        type: 'window.error',
        message: String(message).slice(0, 500),
        filename: event?.filename ? String(event.filename).slice(0, 300) : null,
        lineno: event?.lineno ?? null,
        colno: event?.colno ?? null,
    });
});

window.addEventListener('unhandledrejection', (event) => {
    const reason = event?.reason;
    const message =
        typeof reason === 'string'
            ? reason
            : reason?.message
              ? String(reason.message)
              : '';
    if (!message) return;
    recordClientError({
        type: 'unhandledrejection',
        message: message.slice(0, 500),
    });
});

function resolveErrorReportEndpoint() {
    return document.querySelector('meta[name="reo-error-report-url"]')?.getAttribute('content') || '/error-reports';
}

export async function reoReportError(payload = {}) {
    const endpoint = resolveErrorReportEndpoint();
    const latestCaptured = capturedClientErrors[capturedClientErrors.length - 1] || null;
    const body = {
        source: String(payload.source || 'portal-ui'),
        http_status: Number(payload.http_status || 500),
        url: String(payload.url || window.location.href),
        method: String(payload.method || 'GET'),
        error_message: String(
            payload.error_message ||
                payload.message ||
                latestCaptured?.message ||
                'User reported an interface issue.',
        ).slice(0, 2000),
        user_notes: payload.user_notes ? String(payload.user_notes).slice(0, 2000) : null,
        client_context: {
            page_url: window.location.href,
            page_title: document.title || null,
            viewport: `${window.innerWidth}x${window.innerHeight}`,
            recent_js_errors: capturedClientErrors.slice(-3),
            ...(payload.client_context || payload.context || {}),
        },
    };

    const { response, payload: data } = await fetchJsonWithCsrf(endpoint, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(body),
    });

    if (!response.ok || (data && data.ok === false)) {
        const errMsg =
            data?.message ||
            (data?.errors ? Object.values(data.errors).flat()[0] : null) ||
            `Unable to submit report right now (HTTP ${response.status}).`;
        throw new Error(errMsg);
    }

    return data || { ok: true, reference_code: null, message: 'Issue report sent to Super Admin.' };
}
window.reoReportError = reoReportError;

Alpine.store('errorReport', {
    open: false,
    submitting: false,
    submitted: false,
    referenceCode: '',
    submitError: '',
    source: 'portal-ui',
    httpStatus: 500,
    url: '',
    errorMessage: '',
    userNotes: '',
    extraContext: null,

    openModal(prefill = {}) {
        const latestCaptured = capturedClientErrors[capturedClientErrors.length - 1] || null;
        this.source = String(prefill.source || 'portal-ui');
        this.httpStatus = Number(prefill.http_status || 500);
        this.url = String(prefill.url || window.location.href);
        this.errorMessage = String(prefill.message || prefill.error_message || latestCaptured?.message || '');
        this.userNotes = String(prefill.user_notes || '');
        this.extraContext = prefill.context || prefill.client_context || null;
        this.submitting = false;
        this.submitted = false;
        this.referenceCode = '';
        this.submitError = '';
        this.open = true;
        document.documentElement.classList.add('overflow-hidden');
    },

    close() {
        this.open = false;
        this.submitting = false;
        if (!Alpine.store('drawers').active && !window.__REO_VIEWER_FULLSCREEN__) {
            document.documentElement.classList.remove('overflow-hidden');
        }
    },

    async submit() {
        if (this.submitting) return;
        const summary = this.errorMessage.trim();
        const notes = this.userNotes.trim();
        if (!summary && !notes) {
            this.submitError = 'Please briefly describe the error or issue you encountered.';
            return;
        }

        this.submitting = true;
        this.submitError = '';

        try {
            const result = await reoReportError({
                source: this.source,
                http_status: this.httpStatus,
                url: this.url || window.location.href,
                error_message: summary || notes,
                user_notes: notes || null,
                client_context: this.extraContext || undefined,
            });
            this.submitted = true;
            this.referenceCode = result?.reference_code || '';
            reoToast(
                'success',
                'Issue Reported',
                result?.message ||
                    (this.referenceCode
                        ? `Report ${this.referenceCode} sent to Super Admin.`
                        : 'Your error report has been sent to Super Admin.'),
            );
        } catch (err) {
            this.submitError = err?.message || 'Unable to send error report. Please try again.';
        } finally {
            this.submitting = false;
        }
    },
});

export function reoOpenErrorReportModal(prefill = {}) {
    Alpine.store('errorReport').openModal(prefill);
}
window.reoOpenErrorReportModal = reoOpenErrorReportModal;
window.reoReportIssue = reoOpenErrorReportModal;

/* ==========================================================================
   4. Role-Aware Notification Bell (`reoNotifications(endpointOrConfig)`)
      30-second visibility-aware polling (pauses on hidden tab, refreshes on focus)
   ========================================================================== */
export function reoNotifications(endpointOrConfig = '/notifications') {
    const cfg =
        typeof endpointOrConfig === 'string'
            ? { endpoint: endpointOrConfig }
            : { endpoint: '/notifications', ...(endpointOrConfig || {}) };

    const endpoint = cfg.endpoint || '/notifications';
    const markReadUrlTemplate = cfg.markReadUrlTemplate || `${endpoint.replace(/\/$/, '')}/{id}/read`;
    const markAllReadUrl = cfg.markAllReadUrl || `${endpoint.replace(/\/$/, '')}/read-all`;
    const pollIntervalMs = Math.max(10000, Number(cfg.pollIntervalMs) || 30000);

    let intervalId = null;
    let visibilityHandler = null;
    let reconnectHandler = null;
    let inFlight = false;

    return {
        open: false,
        loading: false,
        items: Array.isArray(cfg.initialItems) ? cfg.initialItems : [],
        unreadCount: Number(cfg.initialUnread) || 0,
        lastFetchedAt: null,

        init() {
            this.fetchNotifications();
            this._startPolling();

            visibilityHandler = () => {
                if (document.hidden) {
                    this._stopPolling();
                } else {
                    this.fetchNotifications();
                    this._startPolling();
                }
            };

            reconnectHandler = () => {
                if (!document.hidden) {
                    this.fetchNotifications();
                }
            };

            document.addEventListener('visibilitychange', visibilityHandler);
            window.addEventListener('reo:connection-restored', reconnectHandler);
        },

        destroy() {
            this._stopPolling();
            if (visibilityHandler) document.removeEventListener('visibilitychange', visibilityHandler);
            if (reconnectHandler) window.removeEventListener('reo:connection-restored', reconnectHandler);
        },

        _startPolling() {
            this._stopPolling();
            if (document.hidden) return;
            intervalId = window.setInterval(() => {
                if (!document.hidden && navigator.onLine !== false) {
                    this.fetchNotifications(true);
                }
            }, pollIntervalMs);
        },

        _stopPolling() {
            if (intervalId !== null) {
                window.clearInterval(intervalId);
                intervalId = null;
            }
        },

        toggle() {
            this.open = !this.open;
            if (this.open) {
                this.fetchNotifications();
            }
        },

        close() {
            this.open = false;
        },

        async fetchNotifications(silent = false) {
            if (inFlight || navigator.onLine === false) return;
            inFlight = true;
            if (!silent && this.items.length === 0) {
                this.loading = true;
            }

            try {
                const response = await fetch(endpoint, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                if (!response.ok) return;

                const data = await response.json();
                const list = Array.isArray(data?.notifications)
                    ? data.notifications
                    : Array.isArray(data?.items)
                      ? data.items
                      : Array.isArray(data?.data)
                        ? data.data
                        : [];

                this.items = list;
                if (typeof data?.unread_count === 'number') {
                    this.unreadCount = data.unread_count;
                } else {
                    this.unreadCount = list.filter((item) => !item.is_read && !item.read_at).length;
                }
                this.lastFetchedAt = new Date().toISOString();
            } catch {
                // Silent degradation on network hiccups (zero console noise).
            } finally {
                inFlight = false;
                this.loading = false;
            }
        },

        async markRead(notificationId, targetUrl = null) {
            const item = this.items.find((n) => String(n.id) === String(notificationId));
            const wasUnread = item && !item.is_read && !item.read_at;
            if (wasUnread) {
                item.is_read = true;
                item.read_at = new Date().toISOString();
                this.unreadCount = Math.max(0, this.unreadCount - 1);
            }

            try {
                const url = markReadUrlTemplate.replace('{id}', encodeURIComponent(notificationId));
                await fetchJsonWithCsrf(url, { method: 'POST' });
            } catch {
                // Revert optimistic unread badge only if staying on the page.
                if (wasUnread && !targetUrl) {
                    item.is_read = false;
                    item.read_at = null;
                    this.unreadCount += 1;
                }
            }

            if (targetUrl) {
                window.location.assign(targetUrl);
            }
        },

        async markAllRead() {
            if (this.unreadCount === 0) return;
            const previousItems = this.items.map((n) => ({ id: n.id, is_read: n.is_read, read_at: n.read_at }));
            const previousCount = this.unreadCount;

            this.items.forEach((n) => {
                n.is_read = true;
                n.read_at = n.read_at || new Date().toISOString();
            });
            this.unreadCount = 0;

            try {
                const { response } = await fetchJsonWithCsrf(markAllReadUrl, { method: 'POST' });
                if (!response.ok) {
                    throw new Error('Failed');
                }
            } catch {
                previousItems.forEach((prev) => {
                    const current = this.items.find((n) => n.id === prev.id);
                    if (current) {
                        current.is_read = prev.is_read;
                        current.read_at = prev.read_at;
                    }
                });
                this.unreadCount = previousCount;
            }
        },

        timeAgo(isoString) {
            if (!isoString) return '';
            const ts = Date.parse(isoString);
            if (Number.isNaN(ts)) return String(isoString);
            const seconds = Math.max(0, Math.floor((Date.now() - ts) / 1000));
            if (seconds < 60) return 'Just now';
            const minutes = Math.floor(seconds / 60);
            if (minutes < 60) return `${minutes}m ago`;
            const hours = Math.floor(minutes / 60);
            if (hours < 24) return `${hours}h ago`;
            const days = Math.floor(hours / 24);
            if (days < 7) return `${days}d ago`;
            return new Date(ts).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        },
    };
}
window.reoNotifications = reoNotifications;

/* ==========================================================================
   5. Document Preview Controller (`reoDocumentViewer(config)`)
      Bundled PDF.js Canvas + DOCX Preview + Image Zoom + Office/Download Fallback
   ========================================================================== */
const IMAGE_EXTENSIONS = new Set(['jpg', 'jpeg', 'png', 'webp', 'gif']);
const LEGACY_OFFICE_EXTENSIONS = new Set(['doc', 'xls', 'xlsx', 'ppt', 'pptx']);

function normalizeDocExtension(doc) {
    if (!doc) return '';
    if (doc.extension) return String(doc.extension).replace(/^\./, '').toLowerCase();
    const name = String(doc.original_filename || doc.filename || doc.name || '');
    const idx = name.lastIndexOf('.');
    return idx >= 0 ? name.slice(idx + 1).toLowerCase() : '';
}

export function reoDocumentViewer(config = {}) {
    const initialDocs = Array.isArray(config.documents) ? config.documents : [];
    const pdfRenderer = new ReoPdfRenderer();
    let attachedHandler = null;
    let resizeHandler = null;
    let keydownHandler = null;
    let resizeObserver = null;
    let resizeTimer = null;
    let abortController = null;
    let lastMeasuredWidth = 0;

    return {
        protocolId: config.protocolId ?? null,
        documents: initialDocs,
        selectedId: config.initialDocumentId ?? initialDocs[0]?.id ?? null,
        selectedVersion: config.initialVersion || 'current',
        mobileTab: config.initialMobileTab || 'viewer', // 'viewer' | 'documents' | 'evaluation'
        loadingPreview: false,
        previewError: null,
        zoom: 100,
        fitMode: 'width', // 'width' | 'actual'
        pdfPage: 1,
        pdfPageCount: 0,
        pdfViewMode: 'continuous', // 'continuous' | 'single'
        isFullscreen: false,
        filesDrawerOpen: false,
        fallbackIframe: false,

        init() {
            if (!this.selectedId && this.filteredDocuments.length > 0) {
                this.selectedId = this.filteredDocuments[0].id;
            }

            pdfRenderer.onPageChange = (pageNum) => {
                this.pdfPage = pageNum;
            };
            pdfRenderer.onLoaded = ({ numPages, currentPage }) => {
                this.pdfPageCount = numPages;
                this.pdfPage = currentPage;
            };

            attachedHandler = (event) => {
                const detail = event.detail || {};
                if (this.protocolId && detail.protocolId && String(detail.protocolId) !== String(this.protocolId)) {
                    return;
                }
                if (!detail.document) return;
                if (detail.supersedesDocumentId) {
                    this.documents = this.documents.map((doc) =>
                        String(doc.id) === String(detail.supersedesDocumentId) ? { ...doc, is_current: false } : doc,
                    );
                }
                this.documents = [detail.document, ...this.documents.filter((d) => String(d.id) !== String(detail.document.id))];
                this.selectDocument(detail.document);
            };
            window.addEventListener('reo:document-attached', attachedHandler);

            resizeHandler = () => {
                this._scheduleRefit();
            };
            window.addEventListener('resize', resizeHandler, { passive: true });

            keydownHandler = (event) => {
                if (event.key === 'Escape') {
                    if (this.filesDrawerOpen) {
                        event.stopImmediatePropagation();
                        this.filesDrawerOpen = false;
                        return;
                    }
                    if (this.isFullscreen) {
                        event.stopImmediatePropagation();
                        this.toggleFullscreen(false);
                    }
                }
            };
            window.addEventListener('keydown', keydownHandler);

            if (typeof this.$watch === 'function') {
                this.$watch('mobileTab', (tab) => {
                    if (tab === 'viewer') {
                        this._scheduleRefit(true);
                    }
                });
                this.$watch('selectedVersion', () => {
                    const list = this.filteredDocuments;
                    if (list.length > 0 && !list.some((d) => String(d.id) === String(this.selectedId))) {
                        this.selectedId = list[0].id;
                    }
                });
                this.$watch('selectedId', () => {
                    this._emitSelectedDocument();
                    this._loadActiveDocument();
                });
            }

            const runBoot = () => {
                this._bindResizeObserver();
                this._emitSelectedDocument();
                this._loadActiveDocument();
            };

            if (typeof this.$nextTick === 'function') {
                this.$nextTick(runBoot);
            } else {
                window.requestAnimationFrame(runBoot);
            }
        },

        destroy() {
            if (abortController) {
                abortController.abort();
                abortController = null;
            }
            if (resizeTimer) {
                window.clearTimeout(resizeTimer);
                resizeTimer = null;
            }
            if (resizeObserver) {
                resizeObserver.disconnect();
                resizeObserver = null;
            }
            if (attachedHandler) {
                window.removeEventListener('reo:document-attached', attachedHandler);
            }
            if (resizeHandler) {
                window.removeEventListener('resize', resizeHandler);
            }
            if (keydownHandler) {
                window.removeEventListener('keydown', keydownHandler);
            }
            if (this.isFullscreen) {
                window.__REO_VIEWER_FULLSCREEN__ = false;
                document.body.style.overflow = '';
                document.documentElement.classList.remove('reo-viewer-lock');
                if (!Alpine.store('drawers').active) {
                    document.documentElement.classList.remove('overflow-hidden');
                }
            }
            pdfRenderer.destroyDocument();
        },

        _bindResizeObserver() {
            const stageEl = this.$refs?.viewerStage;
            if (!stageEl || typeof ResizeObserver === 'undefined') return;
            if (resizeObserver) resizeObserver.disconnect();

            lastMeasuredWidth = stageEl.clientWidth || 0;
            resizeObserver = new ResizeObserver((entries) => {
                const width = Math.round(entries[0]?.contentRect?.width || 0);
                if (width < 120) return;
                if (Math.abs(width - lastMeasuredWidth) > 8) {
                    lastMeasuredWidth = width;
                    this._scheduleRefit();
                }
            });
            resizeObserver.observe(stageEl);
        },

        _forceRefitNow() {
            if (resizeTimer) {
                window.clearTimeout(resizeTimer);
                resizeTimer = null;
            }
            if (this.previewKind !== 'pdf' || this.fallbackIframe) return;
            const stageEl = this.$refs?.viewerStage;
            if (!stageEl || stageEl.clientWidth < 120) return;
            lastMeasuredWidth = stageEl.clientWidth;
            pdfRenderer.attachElements(stageEl, this.$refs?.pdfPages);
            pdfRenderer.refit({
                fitMode: this.fitMode,
                zoom: this.zoom,
                viewMode: this.pdfViewMode,
                currentPage: this.pdfPage,
            });
        },

        _scheduleRefit(force = false) {
            if (resizeTimer) window.clearTimeout(resizeTimer);
            resizeTimer = window.setTimeout(() => {
                if (this.previewKind !== 'pdf' || this.fallbackIframe) return;
                const stageEl = this.$refs?.viewerStage;
                if (!stageEl || stageEl.clientWidth < 120) return;
                if (force || this.fitMode === 'width') {
                    this._forceRefitNow();
                }
            }, 130);
        },

        _emitSelectedDocument() {
            window.dispatchEvent(
                new CustomEvent('reo:viewer-document-selected', {
                    detail: {
                        protocolId: this.protocolId,
                        document: this.activeDocument,
                    },
                }),
            );
        },

        async _loadActiveDocument() {
            if (abortController) {
                abortController.abort();
                abortController = null;
            }

            const doc = this.activeDocument;
            const kind = this.previewKind;
            const url = doc?.preview_url || doc?.url || '';

            this.previewError = null;
            this.fallbackIframe = false;
            this.pdfPage = 1;
            this.pdfPageCount = 0;

            if (!doc || kind === 'empty' || kind === 'download_fallback') {
                this.loadingPreview = false;
                await pdfRenderer.destroyDocument();
                if (this.$refs?.docxContainer) this.$refs.docxContainer.innerHTML = '';
                return;
            }

            if (kind === 'image') {
                await pdfRenderer.destroyDocument();
                if (this.$refs?.docxContainer) this.$refs.docxContainer.innerHTML = '';
                this.loadingPreview = true;
                return;
            }

            if (kind === 'office') {
                await pdfRenderer.destroyDocument();
                if (this.$refs?.docxContainer) this.$refs.docxContainer.innerHTML = '';
                this.loadingPreview = true;
                return;
            }

            // If no DOM stage refs exist (e.g. legacy custom consumer), do not attempt canvas mount
            if (!this.$refs?.viewerStage) {
                this.loadingPreview = false;
                return;
            }

            abortController = new AbortController();
            const { signal } = abortController;
            this.loadingPreview = true;

            if (kind === 'pdf') {
                if (this.$refs?.docxContainer) this.$refs.docxContainer.innerHTML = '';
                try {
                    const renderNow = async () => {
                        pdfRenderer.attachElements(this.$refs?.viewerStage, this.$refs?.pdfPages);
                        await pdfRenderer.load(url, signal, {
                            viewMode: this.pdfViewMode,
                            fitMode: this.fitMode,
                            zoom: this.zoom,
                            currentPage: 1,
                        });
                    };
                    if (typeof this.$nextTick === 'function') {
                        await this.$nextTick();
                    }
                    await renderNow();
                    if (!signal.aborted) {
                        this.loadingPreview = false;
                    }
                } catch (err) {
                    if (signal.aborted) return;
                    // Graceful CORS fallback to native PDF iframe only if binary fetch failed with a network/CORS TypeError
                    if (err instanceof TypeError && url) {
                        this.fallbackIframe = true;
                        this.loadingPreview = true;
                        return;
                    }
                    this.loadingPreview = false;
                    this.previewError = err?.message || 'Unable to render this PDF document inline. Use Download to inspect it.';
                }
                return;
            }

            if (kind === 'docx') {
                await pdfRenderer.destroyDocument();
                try {
                    if (typeof this.$nextTick === 'function') {
                        await this.$nextTick();
                    }
                    await renderDocxDocument(url, this.$refs?.docxContainer, this.$refs?.docxStyles, signal);
                    if (!signal.aborted) {
                        this.loadingPreview = false;
                    }
                } catch (err) {
                    if (signal.aborted) return;
                    // If R2 signed Office Online URL is available, gracefully fall back to Office embed
                    if (doc.office_embed_url || doc.is_signed_public_url) {
                        this.fallbackIframe = true;
                        this.loadingPreview = true;
                        return;
                    }
                    this.loadingPreview = false;
                    this.previewError = err?.message || 'Unable to render this Word document inline. Use Download to open it locally.';
                }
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
            if (this.selectedVersion === 'all') {
                return this.documents;
            }
            if (this.selectedVersion === 'current') {
                return this.documents.filter((doc) => doc.is_current !== false);
            }
            if (String(this.selectedVersion).startsWith('round-')) {
                const round = Number(String(this.selectedVersion).replace('round-', ''));
                return this.documents.filter((doc) => Number(doc.revision_round ?? 0) === round);
            }
            return this.documents;
        },

        get activeDocument() {
            return (
                this.documents.find((doc) => String(doc.id) === String(this.selectedId)) ||
                this.filteredDocuments[0] ||
                null
            );
        },

        get activeDocumentIndex() {
            const active = this.activeDocument;
            if (!active) return -1;
            return this.filteredDocuments.findIndex((doc) => String(doc.id) === String(active.id));
        },

        get hasPrevDocument() {
            return this.activeDocumentIndex > 0;
        },

        get hasNextDocument() {
            return this.activeDocumentIndex >= 0 && this.activeDocumentIndex < this.filteredDocuments.length - 1;
        },

        get groupedDocuments() {
            const map = new Map();
            this.filteredDocuments.forEach((doc) => {
                const round = doc.revision_round !== undefined && doc.revision_round !== null ? Number(doc.revision_round) : 0;
                const key = `round-${round}`;
                if (!map.has(key)) {
                    map.set(key, {
                        key,
                        round,
                        label: round === 0 ? 'Original Submission (Round 0)' : `Revision Round ${round}`,
                        items: [],
                    });
                }
                map.get(key).items.push(doc);
            });
            return Array.from(map.values()).sort((a, b) => b.round - a.round);
        },

        get activeExtension() {
            return normalizeDocExtension(this.activeDocument);
        },

        get canDownload() {
            const doc = this.activeDocument;
            if (!doc) return false;
            if (doc.is_downloadable === false || doc.can_download === false) return false;
            return Boolean(doc.download_url || doc.preview_url || doc.url);
        },

        get previewKind() {
            const doc = this.activeDocument;
            if (!doc) return 'empty';
            const ext = this.activeExtension;
            const previewUrl = doc.preview_url || doc.url || '';

            if (ext === 'pdf' && previewUrl) {
                return 'pdf';
            }
            if (ext === 'docx' && previewUrl) {
                return 'docx';
            }
            if (IMAGE_EXTENSIONS.has(ext) && previewUrl) {
                return 'image';
            }
            if (LEGACY_OFFICE_EXTENSIONS.has(ext)) {
                if (doc.office_embed_url) {
                    return 'office';
                }
                if (doc.preview_mode === 'office_online' && previewUrl) {
                    return 'office';
                }
                if (doc.is_signed_public_url && previewUrl) {
                    return 'office';
                }
                return 'download_fallback';
            }
            return 'download_fallback';
        },

        get iframeSrc() {
            const doc = this.activeDocument;
            if (!doc) return '';
            const previewUrl = doc.preview_url || doc.url || '';

            if (this.previewKind === 'pdf') {
                return previewUrl;
            }
            if (this.previewKind === 'office' || (this.previewKind === 'docx' && this.fallbackIframe)) {
                if (doc.office_embed_url) return doc.office_embed_url;
                return `https://view.officeapps.live.com/op/embed.aspx?src=${encodeURIComponent(previewUrl)}`;
            }
            return '';
        },

        get downloadUrl() {
            const doc = this.activeDocument;
            if (!doc || !this.canDownload) return '';
            return doc.download_url || doc.preview_url || doc.url || '';
        },

        get openUrl() {
            const doc = this.activeDocument;
            if (!doc || !this.canOpenInNewTab) return '';
            return doc.preview_url || doc.url || '';
        },

        get canOpenInNewTab() {
            return Boolean(
                this.activeDocument &&
                    this.canDownload &&
                    (this.previewKind === 'pdf' || this.previewKind === 'image') &&
                    (this.activeDocument.preview_url || this.activeDocument.url),
            );
        },

        reportViewerError() {
            const doc = this.activeDocument;
            reoOpenErrorReportModal({
                source: 'document-viewer',
                message: this.previewError || 'Document viewer failed to render preview.',
                url: doc?.preview_url || doc?.url || window.location.href,
                context: {
                    protocol_id: this.protocolId,
                    document_id: doc?.id ?? null,
                    filename: doc?.original_filename ?? null,
                    extension: this.activeExtension || null,
                    preview_kind: this.previewKind,
                },
            });
        },

        badgeClassFor(doc) {
            const ext = normalizeDocExtension(doc);
            if (ext === 'pdf') return 'reo-doc-pdf';
            if (ext === 'doc' || ext === 'docx') return 'reo-doc-word';
            if (ext === 'xls' || ext === 'xlsx') return 'reo-doc-excel';
            if (ext === 'ppt' || ext === 'pptx') return 'reo-doc-ppt';
            return 'reo-doc-img';
        },

        formatBytes(bytes) {
            return formatBytes(bytes);
        },

        toggleFilesDrawer(forceState = null) {
            this.filesDrawerOpen = typeof forceState === 'boolean' ? forceState : !this.filesDrawerOpen;
        },

        prevDocument() {
            if (!this.hasPrevDocument) return;
            const prevDoc = this.filteredDocuments[this.activeDocumentIndex - 1];
            if (prevDoc) this.selectDocument(prevDoc);
        },

        nextDocument() {
            if (!this.hasNextDocument) return;
            const nextDoc = this.filteredDocuments[this.activeDocumentIndex + 1];
            if (nextDoc) this.selectDocument(nextDoc);
        },

        selectDocument(docOrId) {
            const id = typeof docOrId === 'object' && docOrId !== null ? docOrId.id : docOrId;
            this.filesDrawerOpen = false;
            if (String(this.selectedId) === String(id)) {
                this.mobileTab = 'viewer';
                this._emitSelectedDocument();
                this._scheduleRefit(true);
                return;
            }
            this.selectedId = id;
            this.zoom = 100;
            this.fitMode = 'width';
            this.previewError = null;
            this.fallbackIframe = false;
            this.mobileTab = 'viewer';
            // If called outside Alpine reactivity ($watch unavailable), emit & load directly
            if (typeof this.$watch !== 'function') {
                this._emitSelectedDocument();
                this._loadActiveDocument();
            }
        },

        onFrameLoaded() {
            this.loadingPreview = false;
        },

        onFrameError() {
            this.loadingPreview = false;
            this.previewError = 'Unable to render an inline preview for this file. Use the download action instead.';
        },

        zoomIn() {
            this.fitMode = 'actual';
            this.zoom = Math.min(250, this.zoom + 25);
            this._applyPdfScale();
        },

        zoomOut() {
            this.fitMode = 'actual';
            this.zoom = Math.max(50, this.zoom - 25);
            this._applyPdfScale();
        },

        setZoom(percent) {
            this.fitMode = 'actual';
            this.zoom = Math.min(250, Math.max(50, Number(percent) || 100));
            this._applyPdfScale();
        },

        resetZoom() {
            this.zoom = 100;
            this.fitMode = 'width';
            this._applyPdfScale();
        },

        fitWidth() {
            this.resetZoom();
        },

        _applyPdfScale() {
            if (this.previewKind !== 'pdf' || this.fallbackIframe) return;
            pdfRenderer.attachElements(this.$refs?.viewerStage, this.$refs?.pdfPages);
            pdfRenderer.render({
                fitMode: this.fitMode,
                zoom: this.zoom,
                viewMode: this.pdfViewMode,
                currentPage: this.pdfPage,
            });
        },

        prevPage() {
            if (this.pdfPage > 1) {
                pdfRenderer.goToPage(this.pdfPage - 1);
            }
        },

        nextPage() {
            if (this.pdfPage < this.pdfPageCount) {
                pdfRenderer.goToPage(this.pdfPage + 1);
            }
        },

        goToPage(n) {
            pdfRenderer.goToPage(n);
        },

        togglePdfViewMode() {
            this.pdfViewMode = this.pdfViewMode === 'continuous' ? 'single' : 'continuous';
            if (this.previewKind === 'pdf' && !this.fallbackIframe) {
                pdfRenderer.attachElements(this.$refs?.viewerStage, this.$refs?.pdfPages);
                pdfRenderer.render({
                    fitMode: this.fitMode,
                    zoom: this.zoom,
                    viewMode: this.pdfViewMode,
                    currentPage: this.pdfPage,
                });
            }
        },

        toggleFullscreen(forceState = null) {
            const next = typeof forceState === 'boolean' ? forceState : !this.isFullscreen;
            this.isFullscreen = next;
            this.filesDrawerOpen = false;
            this.fitMode = 'width';
            this.zoom = 100;
            window.__REO_VIEWER_FULLSCREEN__ = next;

            if (next) {
                document.body.style.overflow = 'hidden';
                document.documentElement.classList.add('overflow-hidden', 'reo-viewer-lock');
            } else {
                document.body.style.overflow = '';
                document.documentElement.classList.remove('reo-viewer-lock');
                if (!Alpine.store('drawers').active && !Alpine.store('errorReport').open) {
                    document.documentElement.classList.remove('overflow-hidden');
                }
            }

            const runMeasuredRefit = () => {
                window.requestAnimationFrame(() => {
                    window.requestAnimationFrame(() => {
                        window.setTimeout(() => {
                            this._forceRefitNow();
                        }, 50);
                    });
                });
            };

            if (typeof this.$nextTick === 'function') {
                this.$nextTick(runMeasuredRefit);
            } else {
                runMeasuredRefit();
            }
        },

        retryPreview() {
            this._loadActiveDocument();
        },
    };
}
window.reoDocumentViewer = reoDocumentViewer;

/* ==========================================================================
   6. Unified Collapsible & APK-Ready Mobile Sidebar Shell (`reoShell()`)
   ========================================================================== */
export function reoShell(storageKey = 'reo_sidebar_collapsed') {
    let keydownHandler = null;
    return {
        mobileSidebarOpen: false,
        sidebarCollapsed: false,

        init() {
            try {
                this.sidebarCollapsed = window.localStorage.getItem(storageKey) === '1';
            } catch {
                this.sidebarCollapsed = false;
            }
            document.documentElement.classList.toggle('reo-sidebar-is-collapsed', this.sidebarCollapsed);

            // Enable sidebar CSS transitions ONLY after initial paint & Alpine hydration settle
            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    document.documentElement.classList.add('reo-ready');
                });
            });

            this.$watch('mobileSidebarOpen', (isOpen) => {
                if (isOpen) {
                    document.documentElement.classList.add('overflow-hidden');
                } else if (!Alpine.store('drawers').active && !window.__REO_VIEWER_FULLSCREEN__) {
                    document.documentElement.classList.remove('overflow-hidden');
                }
            });

            keydownHandler = (event) => {
                if (event.key === 'Escape') {
                    if (Alpine.store('errorReport').open) {
                        Alpine.store('errorReport').close();
                    } else if (Alpine.store('confirm').open) {
                        Alpine.store('confirm').cancel();
                    } else if (window.__REO_VIEWER_FULLSCREEN__) {
                        return;
                    } else if (Alpine.store('drawers').active) {
                        Alpine.store('drawers').close();
                    } else if (this.mobileSidebarOpen) {
                        this.mobileSidebarOpen = false;
                    }
                }
            };
            window.addEventListener('keydown', keydownHandler);
        },

        destroy() {
            if (keydownHandler) window.removeEventListener('keydown', keydownHandler);
            document.documentElement.classList.remove('overflow-hidden');
        },

        toggleMobileSidebar() {
            this.mobileSidebarOpen = !this.mobileSidebarOpen;
        },

        closeMobileSidebar() {
            this.mobileSidebarOpen = false;
        },

        toggleDesktopSidebar() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            document.documentElement.classList.toggle('reo-sidebar-is-collapsed', this.sidebarCollapsed);
            try {
                window.localStorage.setItem(storageKey, this.sidebarCollapsed ? '1' : '0');
            } catch {
                // Ignore storage quota exceptions.
            }
            // Refit any visible PDF canvas after sidebar width transition completes
            window.setTimeout(() => {
                window.dispatchEvent(new Event('resize'));
            }, 220);
        },
    };
}
window.reoShell = reoShell;

/* ==========================================================================
   Register Alpine Data Components & Boot Alpine
   ========================================================================== */
Alpine.data('reoSubmissionWizard', reoSubmissionWizard);
Alpine.data('reoRevisionUploader', reoRevisionUploader);
Alpine.data('reoNotifications', reoNotifications);
Alpine.data('reoDocumentViewer', reoDocumentViewer);
Alpine.data('reoDrawer', reoDrawer);
Alpine.data('reoShell', reoShell);

connectionMonitor.bind();
Alpine.start();

// Hydrate any server-rendered Laravel flash toasts automatically after Alpine starts.
if (Array.isArray(window.__REO_FLASH_TOASTS__)) {
    window.__REO_FLASH_TOASTS__.forEach((toast) => {
        if (toast) {
            reoToast(toast.type || 'info', toast.title || '', toast.message || '');
        }
    });
}

export {
    Alpine,
    Chart,
    connectionMonitor,
    reoSubmissionWizard,
    reoRevisionUploader,
};
