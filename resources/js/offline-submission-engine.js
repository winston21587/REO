/**
 * REO Offline-Resilient & Resumable Submission Engine
 *
 * IndexedDB Database: `reo_offline_v1`
 * Stores:
 *   - `drafts`: keyPath `id` (`${userId}::${draftKey}`) -> step, fields, idempotencyKey, updatedAt
 *   - `files`:  keyPath `id` (UUID), indexes `by_draft`, `by_draft_slot` -> raw File/Blob + upload state
 *
 * Upload API Contract (modernization_plan.md Section 6):
 *   - GET    /health
 *   - GET    /api/csrf-token
 *   - POST   /api/uploads/init              -> mode: 'presigned_put' | 'chunked'
 *   - PUT    /api/uploads/{token}/chunk/{i} -> 2 MB resumable chunks
 *   - POST   /api/uploads/{token}/complete  -> returns staged_upload_id & completed status
 *   - DELETE /api/uploads/{token}           -> cleans up staged chunks/object
 *   - POST   /researcher/protocols          -> <2 KB atomic idempotent JSON submit
 *   - POST   /researcher/protocols/{id}/documents/attach
 *   - POST   /researcher/protocols/{id}/revisions/submit
 */

const DB_NAME = 'reo_offline_v1';
const DB_VERSION = 1;
const STORE_DRAFTS = 'drafts';
const STORE_FILES = 'files';

export const DEFAULT_UPLOAD_LIMITS = Object.freeze({
    maxFileBytes: 25 * 1024 * 1024, // 25 MB
    maxTotalBytes: 150 * 1024 * 1024, // 150 MB
    maxFiles: 20,
    defaultChunkBytes: 2 * 1024 * 1024, // 2 MB
    maxConcurrentUploads: 2,
});

export const DEFAULT_ENDPOINTS = Object.freeze({
    health: '/health',
    csrf: '/api/csrf-token',
    init: '/api/uploads/init',
    complete: '/api/uploads/{token}/complete',
    cancel: '/api/uploads/{token}',
});

const BACKOFF_SCHEDULE_MS = [1000, 2000, 4000, 8000, 15000, 30000];

const EXTENSION_MIME_MAP = Object.freeze({
    pdf: ['application/pdf'],
    doc: ['application/msword'],
    docx: ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    xls: ['application/vnd.ms-excel'],
    xlsx: ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    ppt: ['application/vnd.ms-powerpoint'],
    pptx: ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    jpg: ['image/jpeg', 'image/pjpeg'],
    jpeg: ['image/jpeg', 'image/pjpeg'],
    png: ['image/png'],
    webp: ['image/webp'],
});

/* --------------------------------------------------------------------------
   Pure Utilities: UUID, Bytes, SHA-256, CSRF, Extension/MIME Validation
   -------------------------------------------------------------------------- */

export function generateUuid() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    const bytes = new Uint8Array(16);
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        crypto.getRandomValues(bytes);
    } else {
        for (let i = 0; i < 16; i += 1) {
            bytes[i] = Math.floor(Math.random() * 256);
        }
    }
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

export function formatBytes(bytes) {
    const n = Number(bytes) || 0;
    if (n <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    const exponent = Math.min(Math.floor(Math.log(n) / Math.log(1024)), units.length - 1);
    const value = n / 1024 ** exponent;
    return `${value >= 10 || exponent === 0 ? value.toFixed(0) : value.toFixed(1)} ${units[exponent]}`;
}

export function getExtension(filename) {
    if (!filename || typeof filename !== 'string') return '';
    const lastDot = filename.lastIndexOf('.');
    if (lastDot < 0 || lastDot === filename.length - 1) return '';
    return filename.slice(lastDot + 1).trim().toLowerCase();
}

export function resolveAllowedExtensions(requirement) {
    if (!requirement) {
        return ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp'];
    }
    if (Array.isArray(requirement.allowed_extensions) && requirement.allowed_extensions.length > 0) {
        return Array.from(new Set(requirement.allowed_extensions.map((ext) => String(ext).replace(/^\./, '').toLowerCase())));
    }

    const rawType = String(requirement.file_type || 'PDF').trim();
    const parts = rawType
        .split(',')
        .map((part) => part.trim().toLowerCase())
        .filter(Boolean);

    const extensions = new Set();
    for (const part of parts) {
        if (part === 'pdf') {
            extensions.add('pdf');
        } else if (part === 'word') {
            extensions.add('doc');
            extensions.add('docx');
        } else if (part === 'others' || part === 'other') {
            ['jpg', 'jpeg', 'png', 'webp', 'pdf'].forEach((ext) => extensions.add(ext));
        } else if (part === 'image' || part === 'images') {
            ['jpg', 'jpeg', 'png', 'webp'].forEach((ext) => extensions.add(ext));
        } else if (part === 'excel') {
            extensions.add('xls');
            extensions.add('xlsx');
        } else if (part === 'powerpoint' || part === 'ppt') {
            extensions.add('ppt');
            extensions.add('pptx');
        } else {
            extensions.add(part.replace(/^\./, ''));
        }
    }

    if (extensions.size === 0) {
        extensions.add('pdf');
    }
    return Array.from(extensions);
}

export function acceptStringForRequirement(requirement) {
    return resolveAllowedExtensions(requirement)
        .map((ext) => `.${ext}`)
        .join(',');
}

export function validateFileForSlot(file, requirement, context = {}) {
    const limits = { ...DEFAULT_UPLOAD_LIMITS, ...(context.limits || {}) };
    if (!file) {
        return { valid: false, message: 'No file selected.' };
    }
    if (file.size <= 0) {
        return { valid: false, message: `${file.name} is empty (0 bytes) and cannot be uploaded.` };
    }
    if (file.size > limits.maxFileBytes) {
        return {
            valid: false,
            message: `${file.name} (${formatBytes(file.size)}) exceeds the ${formatBytes(limits.maxFileBytes)} per-file limit.`,
        };
    }

    const ext = getExtension(file.name);
    const allowedExts = resolveAllowedExtensions(requirement);
    if (!ext || !allowedExts.includes(ext)) {
        const readable = allowedExts.map((e) => `.${e.toUpperCase()}`).join(', ');
        return {
            valid: false,
            message: `${file.name} is not an accepted file type. Allowed formats: ${readable}.`,
        };
    }

    const browserMime = String(file.type || '').trim().toLowerCase();
    if (browserMime && browserMime !== 'application/octet-stream') {
        const expectedMimes = EXTENSION_MIME_MAP[ext];
        if (expectedMimes && !expectedMimes.includes(browserMime)) {
            return {
                valid: false,
                message: `${file.name} has file content type "${browserMime}" which does not match .${ext.toUpperCase()}.`,
            };
        }
    }

    const currentCount = Number(context.currentCount) || 0;
    const currentBytes = Number(context.currentBytes) || 0;
    const replacedCount = Number(context.replacedCount) || 0;
    const replacedBytes = Number(context.replacedBytes) || 0;

    const nextCount = currentCount - replacedCount + 1;
    if (nextCount > limits.maxFiles) {
        return {
            valid: false,
            message: `Maximum of ${limits.maxFiles} files per submission reached. Remove a file before adding more.`,
        };
    }

    const nextBytes = currentBytes - replacedBytes + file.size;
    if (nextBytes > limits.maxTotalBytes) {
        return {
            valid: false,
            message: `Adding ${file.name} would exceed the ${formatBytes(limits.maxTotalBytes)} total submission quota (${formatBytes(nextBytes)} total).`,
        };
    }

    return { valid: true, extension: ext };
}

/* --------------------------------------------------------------------------
   Batch Auto-Match File-to-Requirement Scoring Engine
   -------------------------------------------------------------------------- */

const MATCH_STOP_WORDS = new Set([
    'sample',
    'final',
    'v1',
    'v2',
    'v3',
    'draft',
    'revised',
    'signed',
    'copy',
    'form',
    'file',
    'doc',
    'docs',
    'document',
    'documents',
    'the',
    'of',
    'and',
    'for',
    'to',
    'in',
    'a',
    'an',
    'with',
    'by',
    'on',
    'at',
]);

const CANONICAL_SYNONYM_GROUPS = [
    {
        anchors: ['application form', 'application-form', 'fr002'],
        phrases: [
            { text: 'application form', score: 50 },
            { text: 'ethics review application', score: 50 },
            { text: 'reo application', score: 45 },
            { text: 'application', score: 25, wholeWord: true },
        ],
    },
    {
        anchors: ['research protocol', 'research-protocol', 'proposal'],
        excludeReqTerms: ['assessment'],
        phrases: [
            { text: 'research protocol', score: 50 },
            { text: 'protocol proposal', score: 50 },
            { text: 'research proposal', score: 48 },
            { text: 'study proposal', score: 42 },
            { text: 'study protocol', score: 35, excludeFileTerms: ['assessment'] },
            { text: 'proposal', score: 32, wholeWord: true },
            { text: 'protocol', score: 24, wholeWord: true, excludeFileTerms: ['assessment'] },
        ],
    },
    {
        anchors: ['technical review clearance', 'technical-clearance', 'technical clearance'],
        phrases: [
            { text: 'technical review clearance', score: 55 },
            { text: 'technical clearance', score: 50 },
            { text: 'technical review', score: 48 },
            { text: 'technical endorsement', score: 42 },
            { text: 'clearance', score: 22, wholeWord: true, excludeFileTerms: ['ncip'] },
        ],
    },
    {
        anchors: ['data collection', 'data-collection-instruments', 'instruments'],
        phrases: [
            { text: 'data collection instruments', score: 55 },
            { text: 'data collection instrument', score: 55 },
            { text: 'data collection', score: 48 },
            { text: 'survey questionnaire', score: 45 },
            { text: 'interview guide', score: 45 },
            { text: 'observation checklist', score: 45 },
            { text: 'questionnaire', score: 38, wholeWord: true },
            { text: 'instruments', score: 35, wholeWord: true },
            { text: 'instrument', score: 35, wholeWord: true },
        ],
    },
    {
        anchors: ['informed consent', 'informed-consent', 'assent'],
        excludeReqTerms: ['assessment'],
        phrases: [
            { text: 'informed consent assent', score: 55 },
            { text: 'informed consent', score: 48, excludeFileTerms: ['assessment'] },
            { text: 'parental consent', score: 45 },
            { text: 'assent form', score: 45 },
            { text: 'consent form', score: 40, excludeFileTerms: ['assessment'] },
            { text: 'assent', score: 38, wholeWord: true },
            { text: 'icf', score: 36, wholeWord: true },
        ],
    },
    {
        anchors: ['curriculum vitae', 'curriculum-vitae'],
        phrases: [
            { text: 'curriculum vitae', score: 55 },
            { text: 'principal investigator', score: 35 },
            { text: 'resume', score: 35, wholeWord: true },
            { text: 'biodata', score: 35, wholeWord: true },
            { text: 'cv', score: 38, wholeWord: true },
        ],
    },
    {
        anchors: ['study protocol assessment', 'study-protocol-assessment-form', 'fr004'],
        phrases: [
            { text: 'study protocol assessment', score: 55 },
            { text: 'protocol assessment', score: 50 },
            { text: 'study protocol', score: 30 },
        ],
    },
    {
        anchors: ['informed consent assessment', 'informed-consent-assessment-form', 'fr005'],
        phrases: [
            { text: 'informed consent assessment', score: 55 },
            { text: 'consent assessment', score: 50 },
        ],
    },
    {
        anchors: ['exempt review', 'exempt-review-assessment-form', 'fr006'],
        phrases: [
            { text: 'exempt review assessment', score: 55 },
            { text: 'exempt review', score: 50 },
            { text: 'exemption form', score: 45 },
            { text: 'exempt', score: 35, wholeWord: true },
        ],
    },
    {
        anchors: ['official receipt', 'official-receipt'],
        phrases: [
            { text: 'official receipt', score: 55 },
            { text: 'cashier receipt', score: 48 },
            { text: 'payment receipt', score: 45 },
            { text: 'receipt', score: 36, wholeWord: true },
            { text: 'or', score: 36, wholeWord: true },
        ],
    },
    {
        anchors: ['supplementary', 'supplementary-documents'],
        phrases: [
            { text: 'supplementary document', score: 55 },
            { text: 'supplementary', score: 45, wholeWord: true },
            { text: 'supplemental', score: 42, wholeWord: true },
            { text: 'supporting document', score: 42 },
            { text: 'recruitment poster', score: 40 },
            { text: 'moa', score: 38, wholeWord: true },
            { text: 'mou', score: 38, wholeWord: true },
            { text: 'ncip', score: 38, wholeWord: true },
            { text: 'permit', score: 36, wholeWord: true },
            { text: 'permits', score: 36, wholeWord: true },
            { text: 'endorsement letter', score: 34 },
            { text: 'appendix', score: 30, wholeWord: true },
            { text: 'annex', score: 30, wholeWord: true },
        ],
    },
];

function extractFormCodes(rawText) {
    const codes = new Set();
    const str = String(rawText || '');
    const regex = /(?:^|[^a-z0-9])fr[\s._-]?0*(\d{3})(?=$|[^a-z0-9])/gi;
    let match = regex.exec(str);
    while (match) {
        codes.add(`fr${match[1]}`);
        match = regex.exec(str);
    }
    return codes;
}

function normalizeMatchText(rawText, stripExtension = false) {
    let text = String(rawText || '');
    if (stripExtension) {
        text = text.replace(/\.[^.]+$/, '');
        text = text.replace(/^\s*\d{1,3}[\s._-]+/, '');
    }
    text = text.replace(/([a-z])([A-Z])/g, '$1 $2');
    text = text.replace(/[\s_.\-/()[\],:]+/g, ' ');
    return text.toLowerCase().trim();
}

function singularizeToken(token) {
    if (token.length > 4 && token.endsWith('s') && !token.endsWith('ss') && !token.endsWith('us') && !token.endsWith('is')) {
        return token.slice(0, -1);
    }
    return token;
}

function tokenizeMatchText(normalizedText) {
    if (!normalizedText) return [];
    return Array.from(
        new Set(
            normalizedText
                .split(/\s+/)
                .map((token) => singularizeToken(token))
                .filter((token) => token.length >= 2 && !MATCH_STOP_WORDS.has(token)),
        ),
    );
}

function containsPhrase(haystack, phrase, wholeWord = false) {
    if (!haystack || !phrase) return false;
    if (wholeWord || !phrase.includes(' ')) {
        const escaped = phrase.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        return new RegExp(`(?:^|\\s)${escaped}(?:$|\\s)`, 'i').test(haystack);
    }
    return haystack.includes(phrase);
}

/**
 * Matches a File (or filename string) against available document requirements using:
 * 1. Extension compatibility check
 * 2. Normalized filename & requirement tokenization
 * 3. Exact form-code bonus (+100 for FR.002 / FR.004 / FR.005 / FR.006)
 * 4. Canonical keyword synonym scoring
 * 5. Token-overlap Jaccard + containment scoring
 * 6. Unassigned single-file slot preference (while allowing multiple files on `is_multiple` slots)
 */
export function matchFileToRequirement(file, requirements = [], alreadyAssignedReqIds = new Set()) {
    const rawName = typeof file === 'string' ? file : String(file?.name || '');
    const ext = getExtension(rawName);
    if (!ext || !Array.isArray(requirements) || requirements.length === 0) {
        return null;
    }

    const assignedSet = new Set(Array.from(alreadyAssignedReqIds || []).map((id) => String(id)));
    const fileNorm = normalizeMatchText(rawName, true);
    const fileTokens = tokenizeMatchText(fileNorm);
    const fileFormCodes = extractFormCodes(rawName);

    const MIN_MATCH_THRESHOLD = 22;
    let bestCandidate = null;

    for (const req of requirements) {
        const allowedExts = resolveAllowedExtensions(req);
        if (!allowedExts.includes(ext)) {
            continue;
        }

        const reqRaw = `${req.name || ''} ${req.slug || ''}`;
        const reqNorm = normalizeMatchText(reqRaw, false);
        const reqTokens = tokenizeMatchText(reqNorm);
        const reqFormCodes = extractFormCodes(reqRaw);

        let baseScore = 0;

        // 1. Exact form-code bonus (+100) or conflicting form-code penalty (-80)
        if (fileFormCodes.size > 0 && reqFormCodes.size > 0) {
            const hasExactCode = Array.from(fileFormCodes).some((code) => reqFormCodes.has(code));
            baseScore += hasExactCode ? 100 : -80;
        }

        // 2. Canonical keyword synonym scoring (best matching synonym for this requirement)
        let bestSynonymScore = 0;
        for (const group of CANONICAL_SYNONYM_GROUPS) {
            const reqMatchesGroup =
                group.anchors.some((anchor) => reqNorm.includes(anchor) || reqFormCodes.has(anchor)) &&
                !(group.excludeReqTerms || []).some((term) => reqNorm.includes(term));

            if (!reqMatchesGroup) continue;

            for (const entry of group.phrases) {
                if ((entry.excludeFileTerms || []).some((term) => fileNorm.includes(term))) {
                    continue;
                }
                if (containsPhrase(fileNorm, entry.text, Boolean(entry.wholeWord))) {
                    if (entry.score > bestSynonymScore) {
                        bestSynonymScore = entry.score;
                    }
                }
            }
        }
        baseScore += bestSynonymScore;

        // 3. Token-overlap Jaccard + containment score
        if (fileTokens.length > 0 && reqTokens.length > 0) {
            const reqTokenSet = new Set(reqTokens);
            let intersection = 0;
            for (const token of fileTokens) {
                if (reqTokenSet.has(token)) {
                    intersection += 1;
                }
            }
            if (intersection > 0) {
                const unionSize = new Set([...fileTokens, ...reqTokens]).size;
                const jaccard = intersection / unionSize;
                const containment = intersection / Math.min(fileTokens.length, reqTokens.length);
                baseScore += Math.round(jaccard * 35 + containment * 25);
            }
        }

        // 4. Direct normalized slug containment boost
        const slugNorm = normalizeMatchText(req.slug || '', false);
        if (slugNorm && slugNorm.length >= 4 && fileNorm.includes(slugNorm)) {
            baseScore += 15;
        }

        if (baseScore < MIN_MATCH_THRESHOLD) {
            continue;
        }

        // 5. Prefer unassigned single-file slots first; allow multiple files on `is_multiple` slots
        const isAssigned = assignedSet.has(String(req.id));
        const slotPreferenceBonus = req.is_multiple ? 0 : isAssigned ? 0 : 8;
        const totalScore = baseScore + slotPreferenceBonus;

        if (
            !bestCandidate ||
            totalScore > bestCandidate.totalScore ||
            (totalScore === bestCandidate.totalScore && baseScore > bestCandidate.baseScore)
        ) {
            bestCandidate = {
                requirement: req,
                score: baseScore,
                totalScore,
                baseScore,
                confidence: baseScore >= 90 ? 'high' : baseScore >= 45 ? 'medium' : 'low',
            };
        }
    }

    if (!bestCandidate) {
        return null;
    }

    return {
        requirement: bestCandidate.requirement,
        score: bestCandidate.score,
        confidence: bestCandidate.confidence,
    };
}

export async function computeFileSha256(blob) {
    if (typeof crypto === 'undefined' || !crypto.subtle || typeof blob?.arrayBuffer !== 'function') {
        return null;
    }
    try {
        const buffer = await blob.arrayBuffer();
        const digest = await crypto.subtle.digest('SHA-256', buffer);
        const bytes = new Uint8Array(digest);
        return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    } catch {
        return null;
    }
}

export function getCsrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
}

export function setCsrfToken(token) {
    if (!token || typeof token !== 'string') return;
    let meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) {
        meta = document.createElement('meta');
        meta.setAttribute('name', 'csrf-token');
        document.head.appendChild(meta);
    }
    meta.setAttribute('content', token);
    if (window.axios?.defaults?.headers?.common) {
        window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
    }
    document.querySelectorAll('input[name="_token"]').forEach((input) => {
        input.value = token;
    });
}

let inFlightCsrfRefresh = null;

export async function refreshCsrfToken(csrfEndpoint = DEFAULT_ENDPOINTS.csrf) {
    if (inFlightCsrfRefresh) {
        return inFlightCsrfRefresh;
    }
    inFlightCsrfRefresh = (async () => {
        try {
            const response = await fetch(csrfEndpoint, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) return null;
            const data = await response.json();
            const token = data?.token || data?.csrf_token || null;
            if (token) {
                setCsrfToken(token);
            }
            return token;
        } catch {
            return null;
        } finally {
            inFlightCsrfRefresh = null;
        }
    })();

    return inFlightCsrfRefresh;
}

export async function fetchJsonWithCsrf(url, options = {}, csrfEndpoint = DEFAULT_ENDPOINTS.csrf) {
    const execute = async () => {
        const headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        headers.set('X-Requested-With', 'XMLHttpRequest');
        const token = getCsrfToken();
        if (token) {
            headers.set('X-CSRF-TOKEN', token);
        }
        return fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers,
        });
    };

    let response = await execute();
    if (response.status === 419) {
        const refreshed = await refreshCsrfToken(csrfEndpoint);
        if (refreshed) {
            response = await execute();
        }
    }

    let payload = null;
    try {
        payload = await response.json();
    } catch {
        payload = null;
    }

    return { response, payload };
}

/* --------------------------------------------------------------------------
   IndexedDB Store (`reo_offline_v1`) with Safe In-Memory Fallback
   -------------------------------------------------------------------------- */

export class OfflineSubmissionStore {
    constructor() {
        this.dbPromise = null;
        this.idbAvailable = typeof indexedDB !== 'undefined';
        this.memoryDrafts = new Map();
        this.memoryFiles = new Map();
    }

    static makeDraftId(userId, draftKey) {
        return `${String(userId ?? 'guest')}::${String(draftKey || 'new-protocol')}`;
    }

    async open() {
        if (!this.idbAvailable) return null;
        if (this.dbPromise) return this.dbPromise;

        this.dbPromise = new Promise((resolve) => {
            try {
                const request = indexedDB.open(DB_NAME, DB_VERSION);

                request.onupgradeneeded = (event) => {
                    const db = event.target.result;
                    if (!db.objectStoreNames.contains(STORE_DRAFTS)) {
                        db.createObjectStore(STORE_DRAFTS, { keyPath: 'id' });
                    }
                    if (!db.objectStoreNames.contains(STORE_FILES)) {
                        const fileStore = db.createObjectStore(STORE_FILES, { keyPath: 'id' });
                        fileStore.createIndex('by_draft', 'draftId', { unique: false });
                        fileStore.createIndex('by_draft_slot', ['draftId', 'requirementKey'], { unique: false });
                    }
                };

                request.onsuccess = () => {
                    const db = request.result;
                    db.onversionchange = () => {
                        db.close();
                        this.dbPromise = null;
                    };
                    resolve(db);
                };

                request.onerror = () => {
                    this.idbAvailable = false;
                    this.dbPromise = null;
                    resolve(null);
                };
            } catch {
                this.idbAvailable = false;
                this.dbPromise = null;
                resolve(null);
            }
        });

        return this.dbPromise;
    }

    async getDraft(userId, draftKey) {
        const id = OfflineSubmissionStore.makeDraftId(userId, draftKey);
        const db = await this.open();
        if (!db) {
            return this.memoryDrafts.get(id) || null;
        }
        return new Promise((resolve) => {
            const tx = db.transaction(STORE_DRAFTS, 'readonly');
            const req = tx.objectStore(STORE_DRAFTS).get(id);
            req.onsuccess = () => resolve(req.result || null);
            req.onerror = () => resolve(this.memoryDrafts.get(id) || null);
        });
    }

    async saveDraft(draft) {
        const id = OfflineSubmissionStore.makeDraftId(draft.userId, draft.draftKey);
        const record = {
            ...draft,
            id,
            updatedAt: new Date().toISOString(),
        };
        this.memoryDrafts.set(id, record);

        const db = await this.open();
        if (!db) return record;

        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_DRAFTS, 'readwrite');
            tx.objectStore(STORE_DRAFTS).put(record);
            tx.oncomplete = () => resolve(record);
            tx.onerror = () => reject(tx.error);
        });
    }

    async deleteDraft(userId, draftKey) {
        const id = OfflineSubmissionStore.makeDraftId(userId, draftKey);
        this.memoryDrafts.delete(id);

        const db = await this.open();
        if (!db) return;

        return new Promise((resolve) => {
            const tx = db.transaction(STORE_DRAFTS, 'readwrite');
            tx.objectStore(STORE_DRAFTS).delete(id);
            tx.oncomplete = () => resolve();
            tx.onerror = () => resolve();
        });
    }

    async getFilesForDraft(userId, draftKey) {
        const draftId = OfflineSubmissionStore.makeDraftId(userId, draftKey);
        const db = await this.open();
        if (!db) {
            return Array.from(this.memoryFiles.values())
                .filter((item) => item.draftId === draftId)
                .sort((a, b) => String(a.createdAt).localeCompare(String(b.createdAt)));
        }

        return new Promise((resolve) => {
            const tx = db.transaction(STORE_FILES, 'readonly');
            const index = tx.objectStore(STORE_FILES).index('by_draft');
            const req = index.getAll(draftId);
            req.onsuccess = () => {
                const items = (req.result || []).sort((a, b) => String(a.createdAt).localeCompare(String(b.createdAt)));
                items.forEach((item) => this.memoryFiles.set(item.id, item));
                resolve(items);
            };
            req.onerror = () => resolve([]);
        });
    }

    async getFileById(fileId) {
        if (this.memoryFiles.has(fileId)) {
            return this.memoryFiles.get(fileId);
        }
        const db = await this.open();
        if (!db) return null;

        return new Promise((resolve) => {
            const tx = db.transaction(STORE_FILES, 'readonly');
            const req = tx.objectStore(STORE_FILES).get(fileId);
            req.onsuccess = () => {
                if (req.result) {
                    this.memoryFiles.set(fileId, req.result);
                }
                resolve(req.result || null);
            };
            req.onerror = () => resolve(null);
        });
    }

    async saveFile(fileRecord) {
        const record = {
            ...fileRecord,
            requirementKey: String(fileRecord.requirementId ?? 'unassigned'),
            updatedAt: new Date().toISOString(),
        };
        this.memoryFiles.set(record.id, record);

        const db = await this.open();
        if (!db) return record;

        return new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_FILES, 'readwrite');
            tx.objectStore(STORE_FILES).put(record);
            tx.oncomplete = () => resolve(record);
            tx.onerror = () => reject(tx.error);
        });
    }

    async updateFilePatch(fileId, patch) {
        const existing = await this.getFileById(fileId);
        if (!existing) return null;
        return this.saveFile({ ...existing, ...patch });
    }

    async deleteFile(fileId) {
        this.memoryFiles.delete(fileId);
        const db = await this.open();
        if (!db) return;

        return new Promise((resolve) => {
            const tx = db.transaction(STORE_FILES, 'readwrite');
            tx.objectStore(STORE_FILES).delete(fileId);
            tx.oncomplete = () => resolve();
            tx.onerror = () => resolve();
        });
    }

    async clearFilesForDraft(userId, draftKey) {
        const files = await this.getFilesForDraft(userId, draftKey);
        for (const file of files) {
            await this.deleteFile(file.id);
        }
        return files;
    }
}

export const offlineStore = new OfflineSubmissionStore();

/* --------------------------------------------------------------------------
   Connection Monitor with Exponential Backoff Health Probes + CSRF Refresh
   -------------------------------------------------------------------------- */

export class ConnectionMonitor {
    constructor(endpoints = DEFAULT_ENDPOINTS) {
        this.endpoints = { ...DEFAULT_ENDPOINTS, ...endpoints };
        this.online = typeof navigator !== 'undefined' ? navigator.onLine !== false : true;
        this.reconnecting = false;
        this.attemptIndex = 0;
        this.timerId = null;
        this.probing = false;
        this.listeners = new Set();
        this.bound = false;

        this._onWindowOnline = () => {
            this.attemptIndex = 0;
            this.probeNow();
        };
        this._onWindowOffline = () => {
            this.reportOffline();
        };
        this._onVisibilityChange = () => {
            if (document.hidden) {
                this._clearTimer();
            } else if (!this.online) {
                this.attemptIndex = 0;
                this.probeNow();
            }
        };
    }

    bind() {
        if (this.bound || typeof window === 'undefined') return;
        this.bound = true;
        window.addEventListener('online', this._onWindowOnline);
        window.addEventListener('offline', this._onWindowOffline);
        document.addEventListener('visibilitychange', this._onVisibilityChange);
    }

    subscribe(callback) {
        this.bind();
        this.listeners.add(callback);
        return () => this.listeners.delete(callback);
    }

    _notify(eventType) {
        const snapshot = {
            online: this.online,
            reconnecting: this.reconnecting,
            attempt: this.attemptIndex,
            eventType,
        };
        this.listeners.forEach((fn) => {
            try {
                fn(snapshot);
            } catch {
                // Keep monitor resilient against subscriber exceptions.
            }
        });
    }

    _clearTimer() {
        if (this.timerId !== null) {
            window.clearTimeout(this.timerId);
            this.timerId = null;
        }
    }

    reportOffline() {
        const wasOnline = this.online;
        this.online = false;
        this.reconnecting = true;
        if (wasOnline) {
            this.attemptIndex = 0;
            this._notify('offline');
            window.dispatchEvent(new CustomEvent('reo:connection-lost'));
        }
        this._scheduleProbe();
    }

    _scheduleProbe() {
        if (this.online || this.timerId !== null || document.hidden) return;
        const delay = BACKOFF_SCHEDULE_MS[Math.min(this.attemptIndex, BACKOFF_SCHEDULE_MS.length - 1)];
        this.timerId = window.setTimeout(() => {
            this.timerId = null;
            this.probeNow();
        }, delay);
    }

    async probeNow() {
        if (this.probing) return this.online;
        this._clearTimer();
        this.probing = true;
        this.reconnecting = true;
        this._notify('probing');

        const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const timeoutId = controller ? window.setTimeout(() => controller.abort(), 5000) : null;

        try {
            const response = await fetch(this.endpoints.health, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: controller?.signal,
            });
            if (timeoutId) window.clearTimeout(timeoutId);

            if (response.ok) {
                const data = await response.json().catch(() => ({ ok: true }));
                if (data?.ok !== false) {
                    const wasOffline = !this.online;
                    await refreshCsrfToken(this.endpoints.csrf);
                    this.online = true;
                    this.reconnecting = false;
                    this.attemptIndex = 0;
                    this._notify(wasOffline ? 'restored' : 'online');
                    if (wasOffline) {
                        window.dispatchEvent(new CustomEvent('reo:connection-restored'));
                    }
                    return true;
                }
            }
            throw new Error('Health probe unsuccessful');
        } catch {
            if (timeoutId) window.clearTimeout(timeoutId);
            this.online = false;
            this.reconnecting = true;
            this.attemptIndex = Math.min(this.attemptIndex + 1, BACKOFF_SCHEDULE_MS.length - 1);
            this._notify('retry_scheduled');
            this._scheduleProbe();
            return false;
        } finally {
            this.probing = false;
        }
    }
}

export const connectionMonitor = new ConnectionMonitor();

/* --------------------------------------------------------------------------
   Resumable Upload Runner (Presigned R2 PUT + 2 MB Resumable Chunked Mode)
   -------------------------------------------------------------------------- */

function toReactiveFileSummary(record) {
    return {
        id: record.id,
        requirementId: record.requirementId,
        slotLabel: record.slotLabel,
        supersedesDocumentId: record.supersedesDocumentId ?? null,
        protocolId: record.protocolId ?? null,
        roleScope: record.roleScope || 'researcher_submission',
        originalFilename: record.originalFilename,
        mimeType: record.mimeType,
        extension: record.extension,
        sizeBytes: record.sizeBytes,
        sha256: record.sha256 ?? null,
        status: record.status,
        progressPct: Number(record.progressPct) || 0,
        uploadMode: record.uploadMode ?? null,
        stagedToken: record.stagedToken ?? null,
        stagedUploadId: record.stagedUploadId ?? null,
        totalChunks: Number(record.totalChunks) || 1,
        uploadedChunks: Array.isArray(record.uploadedChunks) ? [...record.uploadedChunks] : [],
        errorMessage: record.errorMessage ?? null,
        attachedDocumentId: record.attachedDocumentId ?? null,
        createdAt: record.createdAt,
        updatedAt: record.updatedAt,
    };
}

class ResumableUploadRunner {
    constructor({ store, monitor, endpoints, limits, onFileUpdated, onUploaded }) {
        this.store = store;
        this.monitor = monitor;
        this.endpoints = { ...DEFAULT_ENDPOINTS, ...endpoints };
        this.limits = { ...DEFAULT_UPLOAD_LIMITS, ...limits };
        this.onFileUpdated = onFileUpdated;
        this.onUploaded = onUploaded;
        this.activeUploads = new Set();
        this.activeXhrs = new Map();
        this.abortedIds = new Set();
        this.queue = [];
        this.destroyed = false;
    }

    enqueue(fileId) {
        if (this.destroyed || !fileId) return;
        if (!this.activeUploads.has(fileId) && !this.queue.includes(fileId)) {
            this.queue.push(fileId);
        }
        this._drain();
    }

    abort(fileId) {
        this.abortedIds.add(fileId);
        this.queue = this.queue.filter((id) => id !== fileId);
        const xhr = this.activeXhrs.get(fileId);
        if (xhr) {
            try {
                xhr.abort();
            } catch {
                // Ignore abort errors on already closed XHRs.
            }
            this.activeXhrs.delete(fileId);
        }
        this.activeUploads.delete(fileId);
    }

    destroy() {
        this.destroyed = true;
        this.queue = [];
        for (const xhr of this.activeXhrs.values()) {
            try {
                xhr.abort();
            } catch {
                // Ignore cleanup errors.
            }
        }
        this.activeXhrs.clear();
        this.activeUploads.clear();
    }

    _drain() {
        if (this.destroyed || !this.monitor.online) return;
        while (this.activeUploads.size < this.limits.maxConcurrentUploads && this.queue.length > 0) {
            const nextId = this.queue.shift();
            if (!nextId || this.activeUploads.has(nextId)) continue;
            this.activeUploads.add(nextId);
            this._runFile(nextId).finally(() => {
                this.activeUploads.delete(nextId);
                this.activeXhrs.delete(nextId);
                this._drain();
            });
        }
    }

    async _patch(fileId, patch) {
        if (this.abortedIds.has(fileId)) return null;
        const updated = await this.store.updateFilePatch(fileId, patch);
        if (updated && !this.destroyed) {
            this.onFileUpdated?.(toReactiveFileSummary(updated));
        }
        return updated;
    }

    async _runFile(fileId, reinitCount = 0) {
        this.abortedIds.delete(fileId);
        let record = await this.store.getFileById(fileId);
        if (!record || this.destroyed) return;

        if (record.status === 'uploaded' && record.stagedToken) {
            await this.onUploaded?.(toReactiveFileSummary(record));
            return;
        }

        if (!this.monitor.online || (typeof navigator !== 'undefined' && navigator.onLine === false)) {
            await this._patch(fileId, { status: 'paused_offline', errorMessage: null });
            this.monitor.reportOffline();
            return;
        }

        if (!record.file) {
            await this._patch(fileId, {
                status: 'error',
                errorMessage: 'Local file data is missing. Please re-select this file.',
            });
            return;
        }

        try {
            record = await this._patch(fileId, { status: 'uploading', errorMessage: null });
            if (!record) return;

            // Compute SHA-256 lazily if not yet calculated.
            if (!record.sha256) {
                const sha256 = await computeFileSha256(record.file);
                if (sha256) {
                    record = await this._patch(fileId, { sha256 });
                    if (!record) return;
                }
            }

            // Step 1: Initialize staged upload if we do not have a valid server token yet.
            if (!record.stagedToken) {
                const initResult = await this._initUpload(record);
                record = await this._patch(fileId, {
                    stagedToken: initResult.token,
                    uploadMode: initResult.mode,
                    uploadUrl: initResult.upload_url || null,
                    uploadHeaders: initResult.headers || null,
                    chunkUrlTemplate: initResult.chunk_url_template || null,
                    chunkSize: Number(initResult.chunk_size) || this.limits.defaultChunkBytes,
                    totalChunks: Math.max(1, Number(initResult.total_chunks) || 1),
                    uploadedChunks: Array.isArray(initResult.uploaded_chunks) ? initResult.uploaded_chunks : [],
                });
                if (!record) return;
            }

            // Step 2: Transfer payload (direct Cloudflare R2 PUT OR resumable 2 MB chunks).
            if (record.uploadMode === 'presigned_put') {
                await this._uploadPresignedPut(record);
            } else {
                record = await this._uploadChunked(record);
            }
            if (this.abortedIds.has(fileId) || this.destroyed) return;

            // Step 3: Complete & verify staged upload server-side.
            const completed = await this._completeUpload(record);
            const finalRecord = await this._patch(fileId, {
                status: 'uploaded',
                progressPct: 100,
                stagedUploadId: completed.staged_upload_id ?? completed.id ?? null,
                errorMessage: null,
            });
            if (finalRecord) {
                await this.onUploaded?.(toReactiveFileSummary(finalRecord));
            }
        } catch (err) {
            if (this.abortedIds.has(fileId) || this.destroyed) {
                return;
            }

            // Expired server-side staged token or presigned URL: transparently re-init once from local IndexedDB Blob.
            if (err?.code === 'STAGED_EXPIRED' && reinitCount < 1) {
                await this._patch(fileId, {
                    stagedToken: null,
                    uploadUrl: null,
                    uploadHeaders: null,
                    uploadedChunks: [],
                    progressPct: 0,
                });
                return this._runFile(fileId, reinitCount + 1);
            }

            if (err?.isNetworkError || (typeof navigator !== 'undefined' && navigator.onLine === false)) {
                await this._patch(fileId, {
                    status: 'paused_offline',
                    errorMessage: null,
                });
                this.monitor.reportOffline();
                return;
            }

            await this._patch(fileId, {
                status: 'error',
                errorMessage: err?.message || 'Upload failed. Check your file and try again.',
            });
        }
    }

    async _initUpload(record) {
        let result;
        try {
            result = await fetchJsonWithCsrf(
                this.endpoints.init,
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        document_requirement_id: record.requirementId,
                        protocol_id: record.protocolId,
                        slot_label: record.slotLabel,
                        role_scope: record.roleScope || 'researcher_submission',
                        original_filename: record.originalFilename,
                        mime_type: record.mimeType || 'application/octet-stream',
                        extension: record.extension,
                        size_bytes: record.sizeBytes,
                        sha256: record.sha256,
                    }),
                },
                this.endpoints.csrf,
            );
        } catch {
            const netErr = new Error('Network unavailable while starting upload.');
            netErr.isNetworkError = true;
            throw netErr;
        }

        const { response, payload } = result;
        if (!response.ok) {
            if (response.status >= 502 && response.status <= 504) {
                const netErr = new Error('Server temporarily unreachable.');
                netErr.isNetworkError = true;
                throw netErr;
            }
            const firstValidation = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
            throw new Error(firstValidation || payload?.message || `Upload initialization failed (HTTP ${response.status}).`);
        }

        if (!payload?.token) {
            throw new Error('Server did not return a valid upload token.');
        }

        return payload;
    }

    async _uploadPresignedPut(record) {
        if (!record.uploadUrl) {
            const expiredErr = new Error('Presigned upload URL missing.');
            expiredErr.code = 'STAGED_EXPIRED';
            throw expiredErr;
        }

        await new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            this.activeXhrs.set(record.id, xhr);

            xhr.open('PUT', record.uploadUrl, true);
            const headers = record.uploadHeaders || {};
            let hasContentType = false;
            Object.entries(headers).forEach(([key, value]) => {
                if (value !== undefined && value !== null) {
                    if (key.toLowerCase() === 'content-type') hasContentType = true;
                    xhr.setRequestHeader(key, String(value));
                }
            });
            if (!hasContentType && record.mimeType) {
                xhr.setRequestHeader('Content-Type', record.mimeType);
            }

            let lastProgressEmit = 0;
            xhr.upload.onprogress = (evt) => {
                if (!evt.lengthComputable) return;
                const now = Date.now();
                const pct = Math.min(98, Math.round((evt.loaded / evt.total) * 98));
                if (now - lastProgressEmit > 120 || pct >= 98) {
                    lastProgressEmit = now;
                    this._patch(record.id, { progressPct: pct });
                }
            };

            xhr.onload = () => {
                this.activeXhrs.delete(record.id);
                if (xhr.status >= 200 && xhr.status < 300) {
                    this._patch(record.id, { progressPct: 98 }).then(resolve, resolve);
                } else if (xhr.status === 400 || xhr.status === 403) {
                    const expiredErr = new Error('Storage upload URL expired. Retrying...');
                    expiredErr.code = 'STAGED_EXPIRED';
                    reject(expiredErr);
                } else if (xhr.status >= 500 || xhr.status === 0) {
                    const netErr = new Error('Storage upload interrupted.');
                    netErr.isNetworkError = true;
                    reject(netErr);
                } else {
                    reject(new Error(`Direct storage upload failed (HTTP ${xhr.status}).`));
                }
            };

            xhr.onerror = () => {
                this.activeXhrs.delete(record.id);
                const netErr = new Error('Connection dropped during upload.');
                netErr.isNetworkError = true;
                reject(netErr);
            };

            xhr.ontimeout = () => {
                this.activeXhrs.delete(record.id);
                const netErr = new Error('Upload timed out.');
                netErr.isNetworkError = true;
                reject(netErr);
            };

            xhr.onabort = () => {
                this.activeXhrs.delete(record.id);
                resolve();
            };

            xhr.send(record.file);
        });
    }

    async _uploadChunked(record) {
        const chunkSize = Math.max(262144, Number(record.chunkSize) || this.limits.defaultChunkBytes);
        const totalChunks = Math.max(1, Number(record.totalChunks) || Math.ceil(record.sizeBytes / chunkSize));
        let uploadedChunks = new Set(Array.isArray(record.uploadedChunks) ? record.uploadedChunks : []);

        for (let index = 0; index < totalChunks; index += 1) {
            if (this.abortedIds.has(record.id) || this.destroyed) {
                return record;
            }
            if (uploadedChunks.has(index)) {
                continue;
            }

            const start = index * chunkSize;
            const end = Math.min(record.sizeBytes, start + chunkSize);
            const chunkBlob = record.file.slice(start, end);
            const baseCompletedBytes = uploadedChunks.size * chunkSize;

            const chunkPayload = await this._sendSingleChunk(
                record,
                index,
                totalChunks,
                chunkBlob,
                baseCompletedBytes,
                false,
            );

            if (this.abortedIds.has(record.id) || this.destroyed) {
                return record;
            }

            if (Array.isArray(chunkPayload?.uploaded_chunks)) {
                uploadedChunks = new Set(chunkPayload.uploaded_chunks.map((n) => Number(n)));
            } else {
                uploadedChunks.add(index);
            }

            const sortedChunks = Array.from(uploadedChunks).sort((a, b) => a - b);
            const pct = Math.min(98, Math.round((sortedChunks.length / totalChunks) * 98));
            record = await this._patch(record.id, {
                uploadedChunks: sortedChunks,
                progressPct: pct,
            });
            if (!record) return null;
        }

        return record;
    }

    async _sendSingleChunk(record, index, totalChunks, chunkBlob, baseCompletedBytes, isCsrfRetry) {
        const template = record.chunkUrlTemplate || '/api/uploads/{token}/chunk/{index}';
        const url = template
            .replace('{token}', encodeURIComponent(record.stagedToken))
            .replace('{index}', String(index));

        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            this.activeXhrs.set(record.id, xhr);

            xhr.open('PUT', url, true);
            xhr.withCredentials = true;
            xhr.timeout = 60000;
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Content-Type', 'application/octet-stream');
            xhr.setRequestHeader('X-Chunk-Index', String(index));
            xhr.setRequestHeader('X-Total-Chunks', String(totalChunks));

            const csrf = getCsrfToken();
            if (csrf) {
                xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            }

            let lastEmit = 0;
            xhr.upload.onprogress = (evt) => {
                if (!evt.lengthComputable || record.sizeBytes <= 0) return;
                const now = Date.now();
                if (now - lastEmit < 120) return;
                lastEmit = now;
                const uploadedSoFar = Math.min(record.sizeBytes, baseCompletedBytes + evt.loaded);
                const pct = Math.min(98, Math.round((uploadedSoFar / record.sizeBytes) * 98));
                this._patch(record.id, { progressPct: pct });
            };

            xhr.onload = async () => {
                this.activeXhrs.delete(record.id);
                let parsed = null;
                try {
                    parsed = xhr.responseText ? JSON.parse(xhr.responseText) : null;
                } catch {
                    parsed = null;
                }

                if (xhr.status >= 200 && xhr.status < 300) {
                    resolve(parsed || { index });
                    return;
                }

                if (xhr.status === 419 && !isCsrfRetry) {
                    const refreshed = await refreshCsrfToken(this.endpoints.csrf);
                    if (refreshed) {
                        this._sendSingleChunk(record, index, totalChunks, chunkBlob, baseCompletedBytes, true).then(
                            resolve,
                            reject,
                        );
                        return;
                    }
                }

                if (xhr.status === 404 || xhr.status === 410) {
                    const expiredErr = new Error('Staged upload session expired. Restarting upload.');
                    expiredErr.code = 'STAGED_EXPIRED';
                    reject(expiredErr);
                    return;
                }

                if (xhr.status === 0 || (xhr.status >= 502 && xhr.status <= 504)) {
                    const netErr = new Error('Connection lost while uploading chunk.');
                    netErr.isNetworkError = true;
                    reject(netErr);
                    return;
                }

                reject(new Error(parsed?.message || `Chunk ${index + 1} failed (HTTP ${xhr.status}).`));
            };

            xhr.onerror = () => {
                this.activeXhrs.delete(record.id);
                const netErr = new Error('Connection dropped during chunk transfer.');
                netErr.isNetworkError = true;
                reject(netErr);
            };

            xhr.ontimeout = () => {
                this.activeXhrs.delete(record.id);
                const netErr = new Error('Chunk upload timed out.');
                netErr.isNetworkError = true;
                reject(netErr);
            };

            xhr.onabort = () => {
                this.activeXhrs.delete(record.id);
                resolve(null);
            };

            xhr.send(chunkBlob);
        });
    }

    async _completeUpload(record) {
        const url = this.endpoints.complete.replace('{token}', encodeURIComponent(record.stagedToken));
        let result;
        try {
            result = await fetchJsonWithCsrf(
                url,
                {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ sha256: record.sha256 }),
                },
                this.endpoints.csrf,
            );
        } catch {
            const netErr = new Error('Connection lost while verifying uploaded file.');
            netErr.isNetworkError = true;
            throw netErr;
        }

        const { response, payload } = result;
        if (response.status === 404 || response.status === 410) {
            const expiredErr = new Error('Staged upload expired before completion.');
            expiredErr.code = 'STAGED_EXPIRED';
            throw expiredErr;
        }
        if (!response.ok) {
            if (response.status >= 502 && response.status <= 504) {
                const netErr = new Error('Temporary server interruption during verification.');
                netErr.isNetworkError = true;
                throw netErr;
            }
            const firstValidation = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
            throw new Error(firstValidation || payload?.message || `File verification failed (HTTP ${response.status}).`);
        }

        return payload || { token: record.stagedToken, status: 'completed' };
    }

    async cancelServerUpload(stagedToken) {
        if (!stagedToken || !this.monitor.online) return;
        const url = this.endpoints.cancel.replace('{token}', encodeURIComponent(stagedToken));
        try {
            await fetchJsonWithCsrf(url, { method: 'DELETE' }, this.endpoints.csrf);
        } catch {
            // Best-effort server cleanup; orphan GC cron handles unreachable tokens.
        }
    }
}

/* --------------------------------------------------------------------------
   Shared Sync Status Derivation Helper
   -------------------------------------------------------------------------- */

function computeSyncState({ isOnline, isReconnecting, files, savingDraft }) {
    const uploading = files.some((f) => f.status === 'uploading' || f.status === 'queued');
    const paused = files.some((f) => f.status === 'paused_offline' || f.status === 'local_only');
    const errored = files.some((f) => f.status === 'error');

    if (!isOnline) {
        return {
            code: 'offline_saved',
            label: isReconnecting
                ? 'Offline: saved locally, waiting to reconnect'
                : 'Offline: saved on this device',
        };
    }
    if (uploading) {
        return { code: 'uploading', label: 'Uploading files...' };
    }
    if (savingDraft) {
        return { code: 'saving', label: 'Saving draft...' };
    }
    if (errored) {
        return { code: 'error', label: 'Attention required on 1 or more files' };
    }
    if (paused) {
        return { code: 'uploading', label: 'Resuming queued uploads...' };
    }
    if (files.length > 0) {
        return { code: 'synced', label: 'All files uploaded and ready' };
    }
    return { code: 'idle', label: 'Draft auto-saves locally' };
}

/* --------------------------------------------------------------------------
   Alpine Factory 1: New Protocol Guided Offline Submission Wizard
   `window.reoSubmissionWizard(config)`
   -------------------------------------------------------------------------- */

export function reoSubmissionWizard(config = {}) {
    const userId = config.userId ?? 'guest';
    const draftKey = config.draftKey || 'new-protocol';
    const submitUrl = config.submitUrl || '/researcher/protocols';
    const endpoints = { ...DEFAULT_ENDPOINTS, ...(config.endpoints || {}) };
    const limits = { ...DEFAULT_UPLOAD_LIMITS, ...(config.limits || {}) };
    const requirements = Array.isArray(config.requirements) ? config.requirements : [];
    const categories = Array.isArray(config.categories) ? config.categories : [];
    const defaultFields = {
        project_type: '',
        research_category_id: '',
        research_type: '',
        study_title: '',
        adviser_name: '',
        or_number: '',
        ...(config.initialFields || {}),
    };

    let runner = null;
    let unsubscribeMonitor = null;
    let saveTimer = null;

    return {
        // Configuration references
        userId,
        draftKey,
        submitUrl,
        requirements,
        categories,
        limits,

        // Reactive hydration & connectivity state
        ready: false,
        idbAvailable: offlineStore.idbAvailable,
        restoredFromDraft: false,
        isOnline: connectionMonitor.online,
        isReconnecting: connectionMonitor.reconnecting,
        savingDraft: false,
        lastSavedAt: null,

        // Wizard state
        step: 1,
        fields: { ...defaultFields },
        files: [],
        slotErrors: {},
        formErrors: {},
        dragOverSlot: null,
        batchDragOver: false,
        batchSummary: null,
        idempotencyKey: generateUuid(),
        submitting: false,
        submitError: null,

        // ---- Computed Getters ----
        get syncStatus() {
            return computeSyncState({
                isOnline: this.isOnline,
                isReconnecting: this.isReconnecting,
                files: this.files,
                savingDraft: this.savingDraft,
            }).code;
        },

        get syncStatusLabel() {
            return computeSyncState({
                isOnline: this.isOnline,
                isReconnecting: this.isReconnecting,
                files: this.files,
                savingDraft: this.savingDraft,
            }).label;
        },

        get mandatoryRequirements() {
            return this.requirements.filter((req) => Boolean(req.is_mandatory));
        },

        get optionalRequirements() {
            return this.requirements.filter((req) => !req.is_mandatory);
        },

        get batchAcceptString() {
            const exts = new Set();
            for (const req of this.requirements) {
                for (const ext of resolveAllowedExtensions(req)) {
                    exts.add(`.${ext}`);
                }
            }
            return Array.from(exts).join(',');
        },

        get totalFilesCount() {
            return this.files.length;
        },

        get totalBytes() {
            return this.files.reduce((sum, file) => sum + (Number(file.sizeBytes) || 0), 0);
        },

        get totalMbFormatted() {
            return formatBytes(this.totalBytes);
        },

        get maxTotalFormatted() {
            return formatBytes(this.limits.maxTotalBytes);
        },

        get quotaPercent() {
            if (!this.limits.maxTotalBytes) return 0;
            return Math.min(100, Math.round((this.totalBytes / this.limits.maxTotalBytes) * 100));
        },

        get isOverQuota() {
            return this.totalBytes > this.limits.maxTotalBytes || this.totalFilesCount > this.limits.maxFiles;
        },

        get uploadedCount() {
            return this.files.filter((f) => f.status === 'uploaded').length;
        },

        get uploadingCount() {
            return this.files.filter((f) => f.status === 'uploading' || f.status === 'queued').length;
        },

        get pausedCount() {
            return this.files.filter((f) => f.status === 'paused_offline' || f.status === 'local_only').length;
        },

        get errorCount() {
            return this.files.filter((f) => f.status === 'error').length;
        },

        get pendingCount() {
            return this.files.filter((f) => f.status !== 'uploaded').length;
        },

        get allFilesUploaded() {
            return this.files.length > 0 && this.pendingCount === 0 && this.errorCount === 0;
        },

        get missingMandatoryRequirements() {
            return this.mandatoryRequirements.filter((req) => this.filesForSlot(req.id).length === 0);
        },

        get selectedCategory() {
            const id = String(this.fields.research_category_id || '');
            return this.categories.find((cat) => String(cat.id) === id) || null;
        },

        get canProceedStep1() {
            return Boolean(
                String(this.fields.study_title || '').trim() &&
                    String(this.fields.research_category_id || '').trim() &&
                    String(this.fields.research_type || '').trim(),
            );
        },

        get canProceedStep2() {
            return this.missingMandatoryRequirements.length === 0 && !this.isOverQuota && this.errorCount === 0;
        },

        get canSubmit() {
            return (
                this.isOnline &&
                !this.submitting &&
                this.canProceedStep1 &&
                this.missingMandatoryRequirements.length === 0 &&
                this.errorCount === 0 &&
                !this.isOverQuota
            );
        },

        // ---- Lifecycle ----
        async init() {
            runner = new ResumableUploadRunner({
                store: offlineStore,
                monitor: connectionMonitor,
                endpoints,
                limits,
                onFileUpdated: (summary) => this._upsertFileSummary(summary),
            });

            unsubscribeMonitor = connectionMonitor.subscribe((state) => {
                this.isOnline = state.online;
                this.isReconnecting = state.reconnecting;
                if (state.eventType === 'restored') {
                    window.reoToast?.('info', 'Connection Restored', 'Resuming saved protocol uploads.');
                    this._resumePendingUploads();
                } else if (state.eventType === 'offline') {
                    window.reoToast?.(
                        'warning',
                        'Working Offline',
                        'Your form and files remain safely stored on this device.',
                    );
                }
            });

            // Restore draft metadata & files from IndexedDB.
            await this._hydrateFromStore();
            this.idbAvailable = offlineStore.idbAvailable;
            this.ready = true;

            // Watch form fields & step for debounced IndexedDB persistence.
            this.$watch('fields', () => this._scheduleDraftSave(), { deep: true });
            this.$watch('step', () => this._scheduleDraftSave());

            if (this.isOnline) {
                this._resumePendingUploads();
            }
        },

        destroy() {
            if (saveTimer) {
                window.clearTimeout(saveTimer);
                saveTimer = null;
            }
            unsubscribeMonitor?.();
            runner?.destroy();
        },

        async _hydrateFromStore() {
            const [savedDraft, savedFiles] = await Promise.all([
                offlineStore.getDraft(this.userId, this.draftKey),
                offlineStore.getFilesForDraft(this.userId, this.draftKey),
            ]);

            if (savedDraft) {
                this.fields = { ...defaultFields, ...(savedDraft.fields || {}) };
                this.step = Number(savedDraft.step) || 1;
                this.idempotencyKey = savedDraft.idempotencyKey || generateUuid();
                this.lastSavedAt = savedDraft.updatedAt || null;
                this.restoredFromDraft = true;
            }

            if (savedFiles.length > 0) {
                this.restoredFromDraft = true;
                const hydrated = [];
                for (const item of savedFiles) {
                    // Recover any file left in "uploading" after an unexpected browser close.
                    if (item.status === 'uploading') {
                        const nextStatus = this.isOnline ? 'queued' : 'paused_offline';
                        const patched = await offlineStore.updateFilePatch(item.id, { status: nextStatus });
                        hydrated.push(toReactiveFileSummary(patched || { ...item, status: nextStatus }));
                    } else {
                        hydrated.push(toReactiveFileSummary(item));
                    }
                }
                this.files = hydrated;
            }
        },

        _scheduleDraftSave() {
            if (!this.ready) return;
            this.savingDraft = true;
            if (saveTimer) window.clearTimeout(saveTimer);
            saveTimer = window.setTimeout(() => {
                saveTimer = null;
                this._persistDraft();
            }, 350);
        },

        async _persistDraft() {
            try {
                const saved = await offlineStore.saveDraft({
                    userId: this.userId,
                    draftKey: this.draftKey,
                    step: this.step,
                    fields: JSON.parse(JSON.stringify(this.fields)),
                    idempotencyKey: this.idempotencyKey,
                });
                this.lastSavedAt = saved.updatedAt;
            } finally {
                this.savingDraft = false;
            }
        },

        _upsertFileSummary(summary) {
            const idx = this.files.findIndex((f) => f.id === summary.id);
            if (idx >= 0) {
                this.files.splice(idx, 1, summary);
            } else {
                this.files.push(summary);
            }
        },

        _resumePendingUploads() {
            for (const file of this.files) {
                if (
                    file.status === 'queued' ||
                    file.status === 'paused_offline' ||
                    file.status === 'local_only'
                ) {
                    runner?.enqueue(file.id);
                }
            }
        },

        // ---- Navigation & Formatting Helpers ----
        goToStep(targetStep) {
            const clamped = Math.max(1, Math.min(3, Number(targetStep) || 1));
            this.step = clamped;
            this.submitError = null;
        },

        nextStep() {
            if (this.step === 1 && !this.canProceedStep1) {
                this.submitError = 'Complete study title, research category, and research type before continuing.';
                return;
            }
            if (this.step === 2 && this.missingMandatoryRequirements.length > 0) {
                this.submitError = `Add all mandatory documents (${this.missingMandatoryRequirements.length} remaining) before review.`;
                return;
            }
            this.submitError = null;
            this.goToStep(this.step + 1);
        },

        prevStep() {
            this.submitError = null;
            this.goToStep(this.step - 1);
        },

        filesForSlot(requirementId) {
            return this.files.filter((f) => String(f.requirementId) === String(requirementId));
        },

        acceptStringFor(requirement) {
            return acceptStringForRequirement(requirement);
        },

        compatibleRequirementsForExtension(ext) {
            const cleanExt = String(ext || '').replace(/^\./, '').toLowerCase();
            if (!cleanExt) return this.requirements;
            return this.requirements.filter((req) => resolveAllowedExtensions(req).includes(cleanExt));
        },

        formatBytes(bytes) {
            return formatBytes(bytes);
        },

        // ---- Quick Batch Auto-Match Upload ----
        handleBatchInput(event) {
            const fileList = event?.target?.files;
            if (fileList && fileList.length > 0) {
                this.processBatchFiles(fileList);
            }
            if (event?.target) {
                event.target.value = '';
            }
        },

        handleBatchDrop(event) {
            event.preventDefault();
            this.batchDragOver = false;
            const fileList = event?.dataTransfer?.files;
            if (fileList && fileList.length > 0) {
                this.processBatchFiles(fileList);
            }
        },

        async processBatchFiles(fileList) {
            const incoming = Array.from(fileList || []);
            if (incoming.length === 0) return;

            const summary = {
                total: incoming.length,
                matched: [],
                unmatched: [],
                skipped: [],
            };

            const assignedReqIds = new Set(this.files.map((f) => String(f.requirementId)));

            for (const file of incoming) {
                if (!file || file.size <= 0) {
                    summary.skipped.push({
                        id: generateUuid(),
                        fileName: file?.name || 'Unnamed file',
                        reason: 'File is empty (0 bytes) and cannot be uploaded.',
                    });
                    continue;
                }

                if (file.size > this.limits.maxFileBytes) {
                    summary.skipped.push({
                        id: generateUuid(),
                        fileName: file.name,
                        reason: `Exceeds the ${formatBytes(this.limits.maxFileBytes)} per-file size limit (${formatBytes(file.size)}).`,
                    });
                    continue;
                }

                const ext = getExtension(file.name);
                const compatibleReqs = this.compatibleRequirementsForExtension(ext);
                if (!ext || compatibleReqs.length === 0) {
                    summary.skipped.push({
                        id: generateUuid(),
                        fileName: file.name,
                        reason: ext
                            ? `Unsupported file format (.${ext.toUpperCase()}) for this checklist.`
                            : 'File has no recognizable extension.',
                    });
                    continue;
                }

                const match = matchFileToRequirement(file, this.requirements, assignedReqIds);
                if (!match) {
                    summary.unmatched.push({
                        id: generateUuid(),
                        file,
                        fileName: file.name,
                        sizeBytes: file.size,
                        extension: ext,
                        reason: 'Could not auto-match by filename. Choose a compatible document slot below.',
                    });
                    continue;
                }

                const result = await this.addFilesToSlot(match.requirement, [file]);
                if (result.added > 0) {
                    if (!match.requirement.is_multiple) {
                        assignedReqIds.add(String(match.requirement.id));
                    }
                    summary.matched.push({
                        id: generateUuid(),
                        fileName: file.name,
                        sizeBytes: file.size,
                        requirementName: match.requirement.name,
                        requirementId: match.requirement.id,
                    });
                } else {
                    summary.skipped.push({
                        id: generateUuid(),
                        fileName: file.name,
                        reason: result.rejected[0] || `Could not attach to ${match.requirement.name}.`,
                    });
                }
            }

            this.batchSummary = summary;

            if (summary.matched.length > 0 && summary.unmatched.length === 0 && summary.skipped.length === 0) {
                window.reoToast?.(
                    'success',
                    'Batch Auto-Match Complete',
                    `Assigned all ${summary.matched.length} file(s) to their matching document slots.`,
                );
            } else if (summary.matched.length > 0) {
                window.reoToast?.(
                    'info',
                    'Batch Upload Processed',
                    `${summary.matched.length} auto-assigned, ${summary.unmatched.length} awaiting slot selection.`,
                );
            } else if (summary.unmatched.length > 0) {
                window.reoToast?.(
                    'info',
                    'Manual Slot Selection Needed',
                    `${summary.unmatched.length} file(s) could not be matched automatically by filename.`,
                );
            }
        },

        async assignUnmatchedFile(unmatchedId, reqId) {
            if (!this.batchSummary || !reqId) return;
            const itemIndex = this.batchSummary.unmatched.findIndex((item) => item.id === unmatchedId);
            if (itemIndex < 0) return;

            const item = this.batchSummary.unmatched[itemIndex];
            const targetReq = this.requirements.find((r) => String(r.id) === String(reqId));
            if (!targetReq) return;

            const result = await this.addFilesToSlot(targetReq, [item.file]);
            if (result.added > 0) {
                const nextUnmatched = this.batchSummary.unmatched.filter((u) => u.id !== unmatchedId);
                const nextMatched = [
                    ...this.batchSummary.matched,
                    {
                        id: generateUuid(),
                        fileName: item.fileName,
                        sizeBytes: item.sizeBytes,
                        requirementName: targetReq.name,
                        requirementId: targetReq.id,
                    },
                ];
                this.batchSummary = {
                    ...this.batchSummary,
                    matched: nextMatched,
                    unmatched: nextUnmatched,
                };
                window.reoToast?.('success', 'Document Assigned', `${item.fileName} assigned to ${targetReq.name}.`);
            }
        },

        dismissUnmatchedFile(unmatchedId) {
            if (!this.batchSummary) return;
            const nextUnmatched = this.batchSummary.unmatched.filter((u) => u.id !== unmatchedId);
            if (
                nextUnmatched.length === 0 &&
                this.batchSummary.matched.length === 0 &&
                this.batchSummary.skipped.length === 0
            ) {
                this.batchSummary = null;
                return;
            }
            this.batchSummary = {
                ...this.batchSummary,
                unmatched: nextUnmatched,
            };
        },

        clearBatchSummary() {
            this.batchSummary = null;
            this.batchDragOver = false;
        },

        // ---- File Selection, Drag-and-Drop & Validation ----
        handleFileInput(requirement, event) {
            const fileList = event?.target?.files;
            if (fileList && fileList.length > 0) {
                this.addFilesToSlot(requirement, fileList);
            }
            if (event?.target) {
                event.target.value = '';
            }
        },

        handleDrop(requirement, event) {
            event.preventDefault();
            this.dragOverSlot = null;
            const fileList = event?.dataTransfer?.files;
            if (fileList && fileList.length > 0) {
                this.addFilesToSlot(requirement, fileList);
            }
        },

        async addFilesToSlot(requirement, fileList) {
            const incoming = Array.from(fileList || []);
            if (incoming.length === 0) return { added: 0, rejected: [] };

            const reqId = requirement?.id ?? null;
            const isMultiple = Boolean(requirement?.is_multiple);
            const selectedFiles = isMultiple ? incoming : [incoming[0]];

            delete this.slotErrors[reqId];
            let added = 0;
            const rejected = [];

            for (const file of selectedFiles) {
                const existingInSlot = this.filesForSlot(reqId);
                const replacedCount = !isMultiple ? existingInSlot.length : 0;
                const replacedBytes = !isMultiple
                    ? existingInSlot.reduce((sum, f) => sum + (Number(f.sizeBytes) || 0), 0)
                    : 0;

                const check = validateFileForSlot(file, requirement, {
                    limits: this.limits,
                    currentCount: this.totalFilesCount,
                    currentBytes: this.totalBytes,
                    replacedCount,
                    replacedBytes,
                });

                if (!check.valid) {
                    this.slotErrors = { ...this.slotErrors, [reqId]: check.message };
                    rejected.push(check.message);
                    window.reoToast?.('error', 'File Rejected', check.message);
                    continue;
                }

                // If single-file slot, remove previous staged file before replacing.
                if (!isMultiple && existingInSlot.length > 0) {
                    for (const oldFile of existingInSlot) {
                        await this.removeFile(oldFile.id);
                    }
                }

                const draftId = OfflineSubmissionStore.makeDraftId(this.userId, this.draftKey);
                const roleScope =
                    String(requirement?.slug || '').toLowerCase().includes('official-receipt') ||
                    String(requirement?.name || '').toLowerCase().includes('official receipt')
                        ? 'official_receipt'
                        : 'researcher_submission';

                const initialStatus = this.isOnline ? 'queued' : 'paused_offline';
                const record = {
                    id: generateUuid(),
                    draftId,
                    userId: this.userId,
                    draftKey: this.draftKey,
                    requirementId: reqId,
                    slotLabel: requirement?.name || 'Protocol Document',
                    supersedesDocumentId: null,
                    protocolId: null,
                    roleScope,
                    file,
                    originalFilename: file.name,
                    mimeType: file.type || EXTENSION_MIME_MAP[check.extension]?.[0] || 'application/octet-stream',
                    extension: check.extension,
                    sizeBytes: file.size,
                    sha256: null,
                    status: initialStatus,
                    progressPct: 0,
                    uploadMode: null,
                    stagedToken: null,
                    stagedUploadId: null,
                    uploadUrl: null,
                    uploadHeaders: null,
                    chunkUrlTemplate: null,
                    chunkSize: this.limits.defaultChunkBytes,
                    totalChunks: Math.max(1, Math.ceil(file.size / this.limits.defaultChunkBytes)),
                    uploadedChunks: [],
                    errorMessage: null,
                    attachedDocumentId: null,
                    createdAt: new Date().toISOString(),
                    updatedAt: new Date().toISOString(),
                };

                await offlineStore.saveFile(record);
                this._upsertFileSummary(toReactiveFileSummary(record));
                await this._persistDraft();
                added += 1;

                if (this.isOnline) {
                    runner?.enqueue(record.id);
                }
            }

            return { added, rejected };
        },

        async removeFile(fileId) {
            const target = this.files.find((f) => f.id === fileId);
            runner?.abort(fileId);
            this.files = this.files.filter((f) => f.id !== fileId);
            await offlineStore.deleteFile(fileId);
            if (target?.stagedToken) {
                runner?.cancelServerUpload(target.stagedToken);
            }
        },

        async retryFile(fileId) {
            const target = this.files.find((f) => f.id === fileId);
            if (!target) return;
            if (!this.isOnline) {
                const onlineNow = await connectionMonitor.probeNow();
                if (!onlineNow) {
                    window.reoToast?.('warning', 'Still Offline', 'Uploads will resume automatically once connected.');
                    return;
                }
            }
            await offlineStore.updateFilePatch(fileId, { status: 'queued', errorMessage: null });
            const refreshed = await offlineStore.getFileById(fileId);
            if (refreshed) {
                this._upsertFileSummary(toReactiveFileSummary(refreshed));
                runner?.enqueue(fileId);
            }
        },

        async retryAllFailed() {
            const candidates = this.files.filter(
                (f) => f.status === 'error' || f.status === 'paused_offline' || f.status === 'local_only',
            );
            for (const file of candidates) {
                await this.retryFile(file.id);
            }
        },

        async clearDraft(skipConfirm = false) {
            if (!skipConfirm && typeof window.reoConfirm === 'function') {
                const ok = await window.reoConfirm({
                    title: 'Clear Saved Draft',
                    message: 'Remove all locally saved form details and staged files for this draft?',
                    confirmText: 'Clear Draft',
                    cancelText: 'Keep Draft',
                    variant: 'danger',
                });
                if (!ok) return;
            }

            const existing = [...this.files];
            for (const f of existing) {
                runner?.abort(f.id);
                if (f.stagedToken) {
                    runner?.cancelServerUpload(f.stagedToken);
                }
            }
            await offlineStore.clearFilesForDraft(this.userId, this.draftKey);
            await offlineStore.deleteDraft(this.userId, this.draftKey);

            this.files = [];
            this.fields = { ...defaultFields };
            this.step = 1;
            this.slotErrors = {};
            this.formErrors = {};
            this.batchSummary = null;
            this.batchDragOver = false;
            this.submitError = null;
            this.restoredFromDraft = false;
            this.idempotencyKey = generateUuid();
            this.lastSavedAt = null;
            window.reoToast?.('info', 'Draft Cleared', 'You can start a fresh protocol submission.');
        },

        // ---- Atomic <2 KB Idempotent Final Commit ----
        async submitProtocol() {
            if (this.submitting) return;
            this.submitError = null;
            this.formErrors = {};

            if (!this.isOnline) {
                this.submitError = 'You are currently offline. Your draft and files are saved locally and can be submitted once reconnected.';
                return;
            }

            if (this.missingMandatoryRequirements.length > 0) {
                this.submitError = `Upload all mandatory documents before submitting (${this.missingMandatoryRequirements
                    .map((r) => r.name)
                    .join(', ')}).`;
                return;
            }

            if (this.errorCount > 0) {
                this.submitError = 'Resolve or retry failed file uploads before submitting.';
                return;
            }

            if (this.pendingCount > 0) {
                this.submitError = 'Wait for all file uploads to finish before final submission.';
                this._resumePendingUploads();
                return;
            }

            this.submitting = true;
            try {
                await this._persistDraft();

                const body = {
                    ...this.fields,
                    idempotency_key: this.idempotencyKey,
                    staged_uploads: this.files.map((file) => ({
                        token: file.stagedToken,
                        staged_upload_id: file.stagedUploadId,
                        document_requirement_id: file.requirementId,
                        slot_label: file.slotLabel,
                    })),
                };

                const { response, payload } = await fetchJsonWithCsrf(
                    this.submitUrl,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Idempotency-Key': this.idempotencyKey,
                        },
                        body: JSON.stringify(body),
                    },
                    endpoints.csrf,
                );

                if (response.status === 422) {
                    this.formErrors = payload?.errors || {};
                    const firstMsg = Object.values(this.formErrors).flat()[0];
                    this.submitError = firstMsg || payload?.message || 'Please review the highlighted fields.';
                    window.reoToast?.('error', 'Validation Required', this.submitError);
                    return;
                }

                if (!response.ok) {
                    if (response.status >= 502 && response.status <= 504) {
                        connectionMonitor.reportOffline();
                        this.submitError = 'Connection interrupted during submission. Retry safely without creating duplicates.';
                        return;
                    }
                    this.submitError = payload?.message || `Submission failed (HTTP ${response.status}).`;
                    window.reoToast?.('error', 'Submission Failed', this.submitError);
                    return;
                }

                // Success: wipe local IndexedDB draft & rotate idempotency key.
                await offlineStore.clearFilesForDraft(this.userId, this.draftKey);
                await offlineStore.deleteDraft(this.userId, this.draftKey);
                this.files = [];
                this.batchSummary = null;
                this.batchDragOver = false;
                this.restoredFromDraft = false;
                this.idempotencyKey = generateUuid();

                window.reoToast?.(
                    'success',
                    'Protocol Submitted',
                    payload?.message || 'Your research protocol has been recorded for intake triage.',
                );

                const redirectUrl = payload?.redirect_url || payload?.redirect || '/researcher/dashboard';
                window.location.assign(redirectUrl);
            } catch {
                connectionMonitor.reportOffline();
                this.submitError =
                    'Network dropped during submission. Your files and idempotency key are preserved so retrying will not duplicate your submission.';
            } finally {
                this.submitting = false;
            }
        },
    };
}

/* --------------------------------------------------------------------------
   Alpine Factory 2: Delta Revision & Intake Correction Uploader
   `window.reoRevisionUploader(config)`
   -------------------------------------------------------------------------- */

export function reoRevisionUploader(config = {}) {
    const userId = config.userId ?? 'guest';
    const protocolId = config.protocolId;
    const draftKey = config.draftKey || `revision-${protocolId ?? 'draft'}`;
    const attachUrl = config.attachUrl || `/researcher/protocols/${protocolId}/documents/attach`;
    const submitRevisionUrl = config.submitRevisionUrl || `/researcher/protocols/${protocolId}/revisions/submit`;
    const endpoints = { ...DEFAULT_ENDPOINTS, ...(config.endpoints || {}) };
    const limits = { ...DEFAULT_UPLOAD_LIMITS, ...(config.limits || {}) };
    const requirements = Array.isArray(config.requirements) ? config.requirements : [];

    let runner = null;
    let unsubscribeMonitor = null;
    let saveTimer = null;

    return {
        userId,
        protocolId,
        draftKey,
        attachUrl,
        submitRevisionUrl,
        requirements,
        limits,
        existingDocumentsCount: Number(config.existingDocumentsCount) || 0,
        existingDocumentsBytes: Number(config.existingDocumentsBytes) || 0,

        ready: false,
        idbAvailable: offlineStore.idbAvailable,
        restoredFromDraft: false,
        isOnline: connectionMonitor.online,
        isReconnecting: connectionMonitor.reconnecting,
        savingDraft: false,

        notes: config.initialNotes || '',
        files: [],
        attachedDocuments: [],
        slotErrors: {},
        dragOverSlot: null,
        idempotencyKey: generateUuid(),
        submitting: false,
        submitError: null,

        get syncStatus() {
            return computeSyncState({
                isOnline: this.isOnline,
                isReconnecting: this.isReconnecting,
                files: this.files,
                savingDraft: this.savingDraft,
            }).code;
        },

        get syncStatusLabel() {
            return computeSyncState({
                isOnline: this.isOnline,
                isReconnecting: this.isReconnecting,
                files: this.files,
                savingDraft: this.savingDraft,
            }).label;
        },

        get totalFilesCount() {
            const newOnly = this.files.filter((f) => !f.supersedesDocumentId && !f.attachedDocumentId).length;
            return this.existingDocumentsCount + newOnly;
        },

        get totalBytes() {
            const addedBytes = this.files
                .filter((f) => !f.attachedDocumentId)
                .reduce((sum, f) => sum + (Number(f.sizeBytes) || 0), 0);
            return this.existingDocumentsBytes + addedBytes;
        },

        get totalMbFormatted() {
            return formatBytes(this.totalBytes);
        },

        get maxTotalFormatted() {
            return formatBytes(this.limits.maxTotalBytes);
        },

        get quotaPercent() {
            if (!this.limits.maxTotalBytes) return 0;
            return Math.min(100, Math.round((this.totalBytes / this.limits.maxTotalBytes) * 100));
        },

        get pendingCount() {
            return this.files.filter((f) => f.status !== 'uploaded' || !f.attachedDocumentId).length;
        },

        get errorCount() {
            return this.files.filter((f) => f.status === 'error').length;
        },

        get canSubmitRevision() {
            return this.isOnline && !this.submitting && this.pendingCount === 0 && this.errorCount === 0;
        },

        async init() {
            runner = new ResumableUploadRunner({
                store: offlineStore,
                monitor: connectionMonitor,
                endpoints,
                limits,
                onFileUpdated: (summary) => this._upsertFileSummary(summary),
                onUploaded: (summary) => this._attachCompletedUpload(summary),
            });

            unsubscribeMonitor = connectionMonitor.subscribe((state) => {
                this.isOnline = state.online;
                this.isReconnecting = state.reconnecting;
                if (state.eventType === 'restored') {
                    window.reoToast?.('info', 'Connection Restored', 'Resuming queued revision uploads.');
                    this._resumePending();
                }
            });

            await this._hydrate();
            this.idbAvailable = offlineStore.idbAvailable;
            this.ready = true;

            this.$watch('notes', () => this._scheduleSave());

            if (this.isOnline) {
                this._resumePending();
            }
        },

        destroy() {
            if (saveTimer) {
                window.clearTimeout(saveTimer);
                saveTimer = null;
            }
            unsubscribeMonitor?.();
            runner?.destroy();
        },

        async _hydrate() {
            const [savedDraft, savedFiles] = await Promise.all([
                offlineStore.getDraft(this.userId, this.draftKey),
                offlineStore.getFilesForDraft(this.userId, this.draftKey),
            ]);

            if (savedDraft) {
                this.notes = savedDraft.fields?.researcher_notes ?? this.notes;
                this.idempotencyKey = savedDraft.idempotencyKey || generateUuid();
                this.restoredFromDraft = true;
            }

            if (savedFiles.length > 0) {
                this.restoredFromDraft = true;
                const hydrated = [];
                for (const item of savedFiles) {
                    if (item.status === 'uploading') {
                        const nextStatus = this.isOnline ? 'queued' : 'paused_offline';
                        const patched = await offlineStore.updateFilePatch(item.id, { status: nextStatus });
                        hydrated.push(toReactiveFileSummary(patched || { ...item, status: nextStatus }));
                    } else {
                        hydrated.push(toReactiveFileSummary(item));
                    }
                }
                this.files = hydrated;
            }
        },

        _scheduleSave() {
            if (!this.ready) return;
            this.savingDraft = true;
            if (saveTimer) window.clearTimeout(saveTimer);
            saveTimer = window.setTimeout(() => {
                saveTimer = null;
                this._persistDraft();
            }, 350);
        },

        async _persistDraft() {
            try {
                await offlineStore.saveDraft({
                    userId: this.userId,
                    draftKey: this.draftKey,
                    step: 1,
                    fields: { researcher_notes: this.notes },
                    idempotencyKey: this.idempotencyKey,
                });
            } finally {
                this.savingDraft = false;
            }
        },

        _upsertFileSummary(summary) {
            const idx = this.files.findIndex((f) => f.id === summary.id);
            if (idx >= 0) {
                this.files.splice(idx, 1, summary);
            } else {
                this.files.push(summary);
            }
        },

        _resumePending() {
            for (const file of this.files) {
                if (file.status === 'uploaded' && !file.attachedDocumentId && file.stagedToken) {
                    this._attachCompletedUpload(file);
                } else if (
                    file.status === 'queued' ||
                    file.status === 'paused_offline' ||
                    file.status === 'local_only'
                ) {
                    runner?.enqueue(file.id);
                }
            }
        },

        acceptStringFor(requirement) {
            return acceptStringForRequirement(requirement);
        },

        formatBytes(bytes) {
            return formatBytes(bytes);
        },

        filesForDocument(supersedesDocumentId) {
            return this.files.filter((f) => String(f.supersedesDocumentId) === String(supersedesDocumentId));
        },

        filesForSlot(requirementId) {
            return this.files.filter(
                (f) => !f.supersedesDocumentId && String(f.requirementId) === String(requirementId),
            );
        },

        async replaceDocument(supersedesDocumentId, requirement, fileListOrEvent) {
            const fileList = fileListOrEvent?.target?.files || fileListOrEvent?.dataTransfer?.files || fileListOrEvent;
            const file = fileList?.[0];
            if (fileListOrEvent?.target && 'value' in fileListOrEvent.target) {
                fileListOrEvent.target.value = '';
            }
            if (!file) return;
            await this._stageRevisionFile(file, requirement, supersedesDocumentId);
        },

        async uploadForRequirement(requirement, fileListOrEvent) {
            const fileList = fileListOrEvent?.target?.files || fileListOrEvent?.dataTransfer?.files || fileListOrEvent;
            const incoming = Array.from(fileList || []);
            if (fileListOrEvent?.target && 'value' in fileListOrEvent.target) {
                fileListOrEvent.target.value = '';
            }
            for (const file of incoming) {
                await this._stageRevisionFile(file, requirement, null);
            }
        },

        async _stageRevisionFile(file, requirement, supersedesDocumentId = null) {
            const errorKey = supersedesDocumentId ? `doc-${supersedesDocumentId}` : `req-${requirement?.id ?? 'extra'}`;
            delete this.slotErrors[errorKey];

            const check = validateFileForSlot(file, requirement, {
                limits: this.limits,
                currentCount: this.totalFilesCount,
                currentBytes: this.totalBytes,
                replacedCount: supersedesDocumentId ? 1 : 0,
                replacedBytes: 0,
            });

            if (!check.valid) {
                this.slotErrors = { ...this.slotErrors, [errorKey]: check.message };
                window.reoToast?.('error', 'File Rejected', check.message);
                return;
            }

            const draftId = OfflineSubmissionStore.makeDraftId(this.userId, this.draftKey);
            const roleScope =
                String(requirement?.slug || '').toLowerCase().includes('official-receipt') ||
                String(requirement?.name || '').toLowerCase().includes('official receipt')
                    ? 'official_receipt'
                    : 'researcher_submission';

            const record = {
                id: generateUuid(),
                draftId,
                userId: this.userId,
                draftKey: this.draftKey,
                requirementId: requirement?.id ?? null,
                slotLabel: requirement?.name || 'Updated Protocol Document',
                supersedesDocumentId: supersedesDocumentId ?? null,
                protocolId: this.protocolId,
                roleScope,
                file,
                originalFilename: file.name,
                mimeType: file.type || EXTENSION_MIME_MAP[check.extension]?.[0] || 'application/octet-stream',
                extension: check.extension,
                sizeBytes: file.size,
                sha256: null,
                status: this.isOnline ? 'queued' : 'paused_offline',
                progressPct: 0,
                uploadMode: null,
                stagedToken: null,
                stagedUploadId: null,
                uploadUrl: null,
                uploadHeaders: null,
                chunkUrlTemplate: null,
                chunkSize: this.limits.defaultChunkBytes,
                totalChunks: Math.max(1, Math.ceil(file.size / this.limits.defaultChunkBytes)),
                uploadedChunks: [],
                errorMessage: null,
                attachedDocumentId: null,
                createdAt: new Date().toISOString(),
                updatedAt: new Date().toISOString(),
            };

            await offlineStore.saveFile(record);
            this._upsertFileSummary(toReactiveFileSummary(record));
            await this._persistDraft();

            if (this.isOnline) {
                runner?.enqueue(record.id);
            }
        },

        async _attachCompletedUpload(summary) {
            if (!summary?.stagedToken || summary.attachedDocumentId || !this.isOnline) {
                return;
            }

            try {
                const { response, payload } = await fetchJsonWithCsrf(
                    this.attachUrl,
                    {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            token: summary.stagedToken,
                            document_requirement_id: summary.requirementId,
                            supersedes_document_id: summary.supersedesDocumentId,
                        }),
                    },
                    endpoints.csrf,
                );

                if (!response.ok) {
                    if (response.status >= 502 && response.status <= 504) {
                        connectionMonitor.reportOffline();
                        return;
                    }
                    const firstValidation = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
                    const msg = firstValidation || payload?.message || `Failed to attach document (HTTP ${response.status}).`;
                    const updated = await offlineStore.updateFilePatch(summary.id, {
                        status: 'error',
                        errorMessage: msg,
                    });
                    if (updated) this._upsertFileSummary(toReactiveFileSummary(updated));
                    window.reoToast?.('error', 'Attachment Failed', msg);
                    return;
                }

                const doc = payload?.document || payload?.data || payload;
                const attachedId = doc?.id || summary.stagedUploadId || summary.stagedToken;
                const patched = await offlineStore.updateFilePatch(summary.id, {
                    status: 'uploaded',
                    progressPct: 100,
                    attachedDocumentId: attachedId,
                    errorMessage: null,
                });
                if (patched) this._upsertFileSummary(toReactiveFileSummary(patched));

                if (doc) {
                    this.attachedDocuments.push(doc);
                    if (!summary.supersedesDocumentId) {
                        this.existingDocumentsCount += 1;
                    }
                    this.existingDocumentsBytes += Number(summary.sizeBytes) || 0;
                    window.dispatchEvent(
                        new CustomEvent('reo:document-attached', {
                            detail: {
                                protocolId: this.protocolId,
                                document: doc,
                                supersedesDocumentId: summary.supersedesDocumentId,
                            },
                        }),
                    );
                }

                window.reoToast?.(
                    'success',
                    'Document Saved',
                    `${summary.originalFilename} is attached to your working revision draft.`,
                );
            } catch {
                connectionMonitor.reportOffline();
            }
        },

        async removeFile(fileId) {
            const target = this.files.find((f) => f.id === fileId);
            runner?.abort(fileId);
            this.files = this.files.filter((f) => f.id !== fileId);
            await offlineStore.deleteFile(fileId);
            if (target?.stagedToken && !target?.attachedDocumentId) {
                runner?.cancelServerUpload(target.stagedToken);
            }
        },

        async retryFile(fileId) {
            const target = this.files.find((f) => f.id === fileId);
            if (!target) return;
            if (!this.isOnline) {
                const onlineNow = await connectionMonitor.probeNow();
                if (!onlineNow) {
                    window.reoToast?.('warning', 'Still Offline', 'Uploads will resume once connection returns.');
                    return;
                }
            }
            if (target.status === 'uploaded' && target.stagedToken && !target.attachedDocumentId) {
                await this._attachCompletedUpload(target);
                return;
            }
            await offlineStore.updateFilePatch(fileId, { status: 'queued', errorMessage: null });
            const refreshed = await offlineStore.getFileById(fileId);
            if (refreshed) {
                this._upsertFileSummary(toReactiveFileSummary(refreshed));
                runner?.enqueue(fileId);
            }
        },

        async retryAllFailed() {
            const candidates = this.files.filter(
                (f) => f.status === 'error' || f.status === 'paused_offline' || (f.status === 'uploaded' && !f.attachedDocumentId),
            );
            for (const file of candidates) {
                await this.retryFile(file.id);
            }
        },

        async clearDraft() {
            const existing = [...this.files];
            for (const f of existing) {
                runner?.abort(f.id);
                if (f.stagedToken && !f.attachedDocumentId) {
                    runner?.cancelServerUpload(f.stagedToken);
                }
            }
            await offlineStore.clearFilesForDraft(this.userId, this.draftKey);
            await offlineStore.deleteDraft(this.userId, this.draftKey);
            this.files = [];
            this.notes = '';
            this.slotErrors = {};
            this.submitError = null;
            this.restoredFromDraft = false;
            this.idempotencyKey = generateUuid();
        },

        async submitRevision(extraFields = {}) {
            if (this.submitting) return;
            this.submitError = null;

            if (!this.isOnline) {
                this.submitError = 'You are offline. Wait for connection restoration to submit your revision package.';
                return;
            }
            if (this.pendingCount > 0 || this.errorCount > 0) {
                this.submitError = 'Wait for all replacement files to finish attaching before submitting.';
                this._resumePending();
                return;
            }

            this.submitting = true;
            try {
                await this._persistDraft();
                const { response, payload } = await fetchJsonWithCsrf(
                    this.submitRevisionUrl,
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Idempotency-Key': this.idempotencyKey,
                        },
                        body: JSON.stringify({
                            researcher_notes: this.notes,
                            idempotency_key: this.idempotencyKey,
                            ...extraFields,
                        }),
                    },
                    endpoints.csrf,
                );

                if (!response.ok) {
                    if (response.status >= 502 && response.status <= 504) {
                        connectionMonitor.reportOffline();
                        this.submitError = 'Connection dropped during submission. Retry safely without duplicates.';
                        return;
                    }
                    const firstValidation = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
                    this.submitError = firstValidation || payload?.message || `Revision submission failed (HTTP ${response.status}).`;
                    window.reoToast?.('error', 'Submission Failed', this.submitError);
                    return;
                }

                await offlineStore.clearFilesForDraft(this.userId, this.draftKey);
                await offlineStore.deleteDraft(this.userId, this.draftKey);
                this.files = [];
                this.idempotencyKey = generateUuid();

                window.reoToast?.(
                    'success',
                    'Revision Submitted',
                    payload?.message || 'Your revised files have been queued for Secretariat pre-check.',
                );

                if (payload?.redirect_url || payload?.redirect) {
                    window.location.assign(payload.redirect_url || payload.redirect);
                } else {
                    window.location.reload();
                }
            } catch {
                connectionMonitor.reportOffline();
                this.submitError = 'Connection lost while submitting. Your files remain safely stored.';
            } finally {
                this.submitting = false;
            }
        },
    };
}

// Expose global Alpine factories immediately for both inline x-data and programmatic access.
if (typeof window !== 'undefined') {
    window.reoSubmissionWizard = reoSubmissionWizard;
    window.reoRevisionUploader = reoRevisionUploader;
    window.reoConnectionMonitor = connectionMonitor;
    window.reoOfflineStore = offlineStore;
}
