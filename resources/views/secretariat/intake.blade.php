@php
    $tabs = [
        'pending_intake' => 'Pending Intake',
        'incomplete_resubmitted' => 'Resubmitted',
        'incomplete' => 'Awaiting Researcher',
        'flagged' => 'OR / CV Flagged',
    ];

    $requirementsPayload = $requirements->map(fn ($r) => [
        'id' => $r->id,
        'name' => $r->name,
        'slug' => $r->slug,
        'file_type' => $r->file_type,
        'is_mandatory' => (bool) $r->is_mandatory,
    ])->values()->all();
@endphp

<x-layouts.app title="Intake Screening Ledger" subtitle="Verify completeness, official receipts, and investigator CVs before hardcopy scheduling">
    <x-slot:actions>
        <a
            href="{{ route('secretariat.pipeline') }}"
            class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150"
            aria-label="Protocol Pipeline"
            title="Protocol Pipeline"
        >
            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12" />
            </svg>
            <span class="hidden sm:inline">Protocol Pipeline</span>
        </a>
    </x-slot:actions>

    <script>
        window.reoSecretariatIntake = function (config) {
            return {
                triageMap: config.triageMap || {},
                requirements: config.requirements || [],
                selectedId: config.selectedProtocolId ? String(config.selectedProtocolId) : null,
                drawerOpen: false,

                // In-drawer active forms
                orNumberInput: '',
                showRejectOr: false,
                rejectOrRemarks: '',
                showInvalidateCv: false,
                invalidateCvRemarks: '',

                appointmentDate: config.today || '',
                approveNotes: '',
                missingRequirementIds: [],
                incompleteMessage: '',

                // Extra document preview inside checklist & image lightbox
                previewDoc: null,
                lightboxImage: null,
                pdfErrors: {},

                // Async action states
                busyAction: null,
                actionError: '',

                init() {
                    if (this.selectedId && this.triageMap[this.selectedId]) {
                        this.openTriage(this.selectedId);
                    }
                    window.addEventListener('keydown', (e) => {
                        if (e.key === 'Escape') {
                            if (this.lightboxImage) {
                                this.closeImageLightbox();
                                return;
                            }
                            if (this.drawerOpen) {
                                if (window.Alpine?.store('confirm')?.open) {
                                    return;
                                }
                                this.closeTriage();
                            }
                        }
                    });
                },

                get active() {
                    return this.selectedId ? (this.triageMap[this.selectedId] || null) : null;
                },

                openTriage(id) {
                    const key = String(id);
                    if (!this.triageMap[key]) return;
                    this.selectedId = key;
                    const item = this.triageMap[key];
                    this.orNumberInput = item.or_number || '';
                    this.showRejectOr = false;
                    this.rejectOrRemarks = '';
                    this.showInvalidateCv = false;
                    this.invalidateCvRemarks = '';
                    this.approveNotes = '';
                    this.incompleteMessage = '';
                    this.previewDoc = null;
                    this.lightboxImage = null;
                    this.pdfErrors = {};
                    this.actionError = '';

                    // Pre-compute missing mandatory requirement IDs as helpful selection option
                    const present = new Set((item.present_requirement_ids || []).map(Number));
                    this.missingRequirementIds = this.requirements
                        .filter((r) => r.is_mandatory && !present.has(Number(r.id)))
                        .map((r) => Number(r.id));

                    this.drawerOpen = true;
                    document.documentElement.classList.add('overflow-hidden');
                },

                closeTriage() {
                    this.drawerOpen = false;
                    this.previewDoc = null;
                    this.lightboxImage = null;
                    this.pdfErrors = {};
                    this.actionError = '';
                    document.documentElement.classList.remove('overflow-hidden');
                },

                csrfToken() {
                    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                },

                isRequirementPresent(reqId) {
                    if (!this.active) return false;
                    return (this.active.present_requirement_ids || []).map(Number).includes(Number(reqId));
                },

                recomputeCanApprove(item) {
                    const orReady = item.or_status === 'verified';
                    const cvReady = item.cv_status === 'valid' || item.cv_status === 'verified';
                    item.can_approve_intake = orReady && cvReady;
                },

                docPreviewType(doc) {
                    if (!doc) return 'none';
                    if (doc.is_image === true) return 'image';
                    if (doc.is_pdf === true) return 'pdf';
                    if (doc.is_docx === true) return 'docx';
                    const ext = String(doc.extension || '').toLowerCase();
                    if (['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(ext)) return 'image';
                    if (ext === 'pdf') return 'pdf';
                    if (['doc', 'docx'].includes(ext)) return 'docx';
                    return 'download';
                },

                markPdfError(doc) {
                    if (!doc) return;
                    this.pdfErrors[String(doc.id) + '-' + String(doc.version || 1)] = true;
                },

                hasPdfError(doc) {
                    if (!doc) return false;
                    return Boolean(this.pdfErrors[String(doc.id) + '-' + String(doc.version || 1)]);
                },

                openImageLightbox(doc, title) {
                    if (!doc?.preview_url) return;
                    this.lightboxImage = {
                        url: doc.preview_url,
                        filename: doc.original_filename || title || 'Image',
                        title: title || 'Image Preview',
                        version: doc.version || 1,
                        human_size: doc.human_size || '',
                        download_url: doc.download_url || doc.preview_url,
                    };
                },

                closeImageLightbox() {
                    this.lightboxImage = null;
                },

                orStatusClass(status) {
                    if (status === 'verified') return 'reo-status-approved';
                    if (status === 'rejected') return 'reo-status-action';
                    if (status === 'pending') return 'reo-status-triage';
                    return 'reo-status-neutral';
                },

                cvStatusClass(status) {
                    if (status === 'valid') return 'reo-status-approved';
                    if (status === 'invalid') return 'reo-status-action';
                    return 'reo-status-triage';
                },

                cvStatusLabel(status) {
                    if (status === 'valid') return 'Verified';
                    if (status === 'invalid') return 'Invalid / Flagged';
                    return 'Pending Verification';
                },

                formatCurrency(amount) {
                    const num = Number(amount || 0);
                    if (num <= 0) return 'Fee Exempt (PHP 0.00)';
                    return 'PHP ' + num.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },

                async postJson(url, payload, actionKey) {
                    this.busyAction = actionKey;
                    this.actionError = '';
                    try {
                        const response = await fetch(url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': this.csrfToken(),
                            },
                            body: JSON.stringify(payload),
                        });
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok || data.ok === false) {
                            const firstValidation = data.errors ? Object.values(data.errors).flat()[0] : null;
                            const msg = firstValidation || data.message || 'Action could not be completed.';
                            this.actionError = msg;
                            window.reoToast?.('error', 'Action Failed', msg);
                            return null;
                        }
                        window.reoToast?.('success', 'Updated', data.message || 'Intake record updated.');
                        return data;
                    } catch {
                        const msg = 'Network error while communicating with the server. Please try again.';
                        this.actionError = msg;
                        window.reoToast?.('error', 'Connection Error', msg);
                        return null;
                    } finally {
                        this.busyAction = null;
                    }
                },

                async verifyOr() {
                    if (!this.active) return;
                    const data = await this.postJson(
                        this.active.routes.verify_or,
                        { or_number: this.orNumberInput.trim() || null },
                        'verify_or'
                    );
                    if (data) {
                        this.active.or_status = data.protocol?.or_status || 'verified';
                        this.active.or_status_label = data.protocol?.or_status_label || 'Verified';
                        this.active.or_number = data.protocol?.or_number || this.orNumberInput.trim();
                        this.active.or_rejection_remarks = null;
                        this.showRejectOr = false;
                        this.recomputeCanApprove(this.active);
                    }
                },

                async rejectOr() {
                    if (!this.active) return;
                    if (this.rejectOrRemarks.trim().length < 5) {
                        this.actionError = 'Please enter rejection remarks (at least 5 characters) explaining why the Official Receipt was rejected.';
                        return;
                    }
                    const data = await this.postJson(
                        this.active.routes.reject_or,
                        { remarks: this.rejectOrRemarks.trim() },
                        'reject_or'
                    );
                    if (data) {
                        this.active.or_status = 'rejected';
                        this.active.or_status_label = 'Rejected';
                        this.active.or_rejection_remarks = this.rejectOrRemarks.trim();
                        this.active.status = data.protocol?.status || 'incomplete';
                        this.active.status_label = data.protocol?.status_label || 'Incomplete';
                        this.showRejectOr = false;
                        this.rejectOrRemarks = '';
                        this.recomputeCanApprove(this.active);
                    }
                },

                async verifyCv() {
                    if (!this.active) return;
                    const data = await this.postJson(this.active.routes.verify_cv, {}, 'verify_cv');
                    if (data) {
                        this.active.cv_status = data.protocol?.cv_status || 'valid';
                        this.active.cv_remarks = null;
                        this.showInvalidateCv = false;
                        this.recomputeCanApprove(this.active);
                    }
                },

                async invalidateCv() {
                    if (!this.active) return;
                    if (this.invalidateCvRemarks.trim().length < 5) {
                        this.actionError = 'Please enter remarks (at least 5 characters) explaining the CV classification mismatch.';
                        return;
                    }
                    const data = await this.postJson(
                        this.active.routes.invalidate_cv,
                        { remarks: this.invalidateCvRemarks.trim() },
                        'invalidate_cv'
                    );
                    if (data) {
                        this.active.cv_status = 'invalid';
                        this.active.cv_remarks = this.invalidateCvRemarks.trim();
                        this.active.status = data.protocol?.status || 'incomplete';
                        this.active.status_label = data.protocol?.status_label || 'Incomplete';
                        this.showInvalidateCv = false;
                        this.invalidateCvRemarks = '';
                        this.recomputeCanApprove(this.active);
                    }
                },

                async approveIntake() {
                    if (!this.active) return;
                    const confirmed = await window.reoConfirm?.({
                        title: 'Approve Intake & Schedule Hardcopy',
                        message: `Confirm completeness for ${this.active.display_code}? The protocol will advance to Awaiting Hardcopy and the researcher will be notified.`,
                        confirmText: 'Approve Intake',
                        variant: 'success',
                    });
                    if (confirmed === false) return;

                    const data = await this.postJson(
                        this.active.routes.approve,
                        {
                            appointment_date: this.appointmentDate || null,
                            notes: this.approveNotes.trim() || null,
                        },
                        'approve_intake'
                    );
                    if (data) {
                        window.setTimeout(() => window.location.reload(), 450);
                    }
                },

                async flagIncomplete() {
                    if (!this.active) return;
                    if (this.incompleteMessage.trim().length < 5) {
                        this.actionError = 'Please provide detailed instructions (at least 5 characters) for the researcher before returning the submission.';
                        return;
                    }
                    const confirmed = await window.reoConfirm?.({
                        title: 'Return Submission as Incomplete',
                        message: `Return ${this.active.display_code} to the researcher? They will be notified of all flagged requirements and instructions.`,
                        confirmText: 'Return Incomplete',
                        variant: 'danger',
                    });
                    if (confirmed === false) return;

                    const data = await this.postJson(
                        this.active.routes.incomplete,
                        {
                            message: this.incompleteMessage.trim(),
                            missing_requirement_ids: this.missingRequirementIds.map(Number),
                        },
                        'flag_incomplete'
                    );
                    if (data) {
                        window.setTimeout(() => window.location.reload(), 450);
                    }
                },
            };
        };
    </script>

    <div
        x-data="reoSecretariatIntake({
            triageMap: @js($triageMap),
            requirements: @js($requirementsPayload),
            selectedProtocolId: @js($selectedProtocolId),
            today: @js(now()->toDateString()),
        })"
        class="space-y-5"
    >
        {{-- Stage Tabs + Search Bar --}}
        <div class="reo-card">
            <div class="reo-tabs px-4 overflow-x-auto no-scrollbar whitespace-nowrap" role="tablist" aria-label="Intake queues">
                @foreach ($tabs as $tabKey => $tabLabel)
                    @php
                        $isActive = $activeTab === $tabKey;
                        $count = (int) ($tabCounts[$tabKey] ?? 0);
                    @endphp
                    <a
                        href="{{ route('secretariat.intake', array_filter(['tab' => $tabKey, 'search' => $search])) }}"
                        role="tab"
                        aria-selected="{{ $isActive ? 'true' : 'false' }}"
                        class="reo-tab transition-colors duration-150 {{ $isActive ? 'reo-tab-active' : '' }}"
                    >
                        <span>{{ $tabLabel }}</span>
                        <span class="reo-tabular text-xs font-bold {{ $isActive ? 'text-crimson' : 'text-ink-muted' }}">
                            ({{ number_format($count) }})
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <form method="GET" action="{{ route('secretariat.intake') }}" class="flex flex-1 flex-col sm:flex-row items-stretch sm:items-center gap-2.5 max-w-2xl">
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    <div class="relative flex-1 min-w-0">
                        <label for="intake-search" class="sr-only">Search protocols</label>
                        <svg class="w-4 h-4 text-ink-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 11a6 6 0 1 1-12 0 6 6 0 0 1 12 0Z" />
                        </svg>
                        <input
                            id="intake-search"
                            type="search"
                            name="search"
                            value="{{ $search }}"
                            placeholder="Search protocol code, title, researcher, OR number..."
                            class="reo-input pl-9"
                        >
                    </div>
                    <button type="submit" class="reo-btn reo-btn-primary reo-btn-sm min-h-[44px] transition-colors duration-150">Filter</button>
                    @if ($search !== '')
                        <a href="{{ route('secretariat.intake', ['tab' => $activeTab]) }}" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150">Reset</a>
                    @endif
                </form>

                <p class="text-xs text-ink-muted reo-tabular shrink-0">
                    Showing {{ $protocols->firstItem() ?? 0 }} to {{ $protocols->lastItem() ?? 0 }} of {{ number_format($protocols->total()) }} submissions
                </p>
            </div>
        </div>

        {{-- Dense 20-Row Operational Intake Ledger --}}
        <div class="reo-ledger-wrap">
            @if ($protocols->isEmpty())
                <div class="p-8">
                    <x-ui.empty-state
                        title="No submissions in this intake queue"
                        description="Protocols awaiting screening, resubmission review, or OR/CV verification will appear here."
                    />
                </div>
            @else
                {{-- Desktop Table View (5 balanced table-fixed columns, zero horizontal scroll) --}}
                <div class="hidden lg:block overflow-hidden">
                    <table class="reo-ledger-table w-full table-fixed">
                        <thead>
                            <tr>
                                <th class="reo-ledger-th w-[38%] px-3 xl:px-4">Protocol &amp; Investigator</th>
                                <th class="reo-ledger-th w-[18%] px-3 xl:px-4">Category &amp; Fee</th>
                                <th class="reo-ledger-th w-[18%] px-3 xl:px-4">OR / CV Checks</th>
                                <th class="reo-ledger-th w-[14%] px-3 xl:px-4">Stage</th>
                                <th class="reo-ledger-th w-[12%] px-3 xl:px-4 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($protocols as $protocol)
                                @php
                                    $orTone = match ($protocol->or_status->value) {
                                        'verified' => 'reo-status-approved',
                                        'rejected' => 'reo-status-action',
                                        'pending' => 'reo-status-triage',
                                        default => 'reo-status-neutral',
                                    };
                                    $cvTone = match ($protocol->cv_status) {
                                        'valid' => 'reo-status-approved',
                                        'invalid' => 'reo-status-action',
                                        default => 'reo-status-triage',
                                    };
                                    $cvText = match ($protocol->cv_status) {
                                        'valid' => 'Verified',
                                        'invalid' => 'Invalid',
                                        default => 'Pending',
                                    };
                                    $feeAmount = (float) $protocol->category_fee_snapshot;
                                    $feeDisplay = $feeAmount <= 0
                                        ? 'Fee Exempt'
                                        : '&#8369;' . number_format($feeAmount, $feeAmount == floor($feeAmount) ? 0 : 2);
                                @endphp
                                <tr
                                    class="reo-ledger-row cursor-pointer transition-colors duration-150"
                                    @click="openTriage({{ $protocol->id }})"
                                >
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <span class="reo-code shrink-0">{{ $protocol->display_code }}</span>
                                                <span class="text-xs text-ink-muted reo-tabular truncate" title="{{ $protocol->created_at?->format('M d, Y g:i A') }}">
                                                    {{ $protocol->created_at?->format('M d') }}
                                                </span>
                                            </div>
                                            <p class="mt-1 line-clamp-1 font-medium text-ink text-sm leading-snug" title="{{ $protocol->study_title }}">
                                                {{ $protocol->study_title }}
                                            </p>
                                            <p class="mt-0.5 text-xs text-ink-muted truncate" title="{{ $protocol->researcher?->user?->full_name }} ({{ $protocol->researcher?->resolved_college_name }})">
                                                {{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}
                                                @if ($protocol->researcher?->resolved_college_name)
                                                    &middot; {{ $protocol->researcher->resolved_college_name }}
                                                @endif
                                            </p>
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <p class="text-xs font-medium text-ink truncate" title="{{ $protocol->category_name_snapshot ?: $protocol->project_type }}">
                                            {{ $protocol->category_name_snapshot ?: $protocol->project_type }}
                                        </p>
                                        <p class="text-xs text-ink-muted reo-tabular mt-0.5">
                                            {!! $feeDisplay !!}
                                        </p>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <div class="space-y-1 min-w-0">
                                            <div class="flex items-center gap-1.5 min-w-0">
                                                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted shrink-0">OR:</span>
                                                <span
                                                    class="reo-status {{ $orTone }} !text-[11px] truncate"
                                                    title="{{ $protocol->or_number ? 'OR #' . $protocol->or_number . ' (' . $protocol->or_status->label() . ')' : $protocol->or_status->label() }}"
                                                >
                                                    {{ $protocol->or_status->label() }}
                                                </span>
                                            </div>
                                            <div class="flex items-center gap-1.5 min-w-0">
                                                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted shrink-0">CV:</span>
                                                <span class="reo-status {{ $cvTone }} !text-[11px] truncate">
                                                    {{ $cvText }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 align-middle">
                                        <div class="[&_.reo-status]:!whitespace-normal [&_.reo-status]:leading-snug">
                                            <x-ui.status-badge :status="$protocol->status" />
                                        </div>
                                    </td>
                                    <td class="reo-ledger-td px-3 xl:px-4 text-right align-middle" @click.stop>
                                        <button
                                            type="button"
                                            @click="openTriage({{ $protocol->id }})"
                                            class="reo-btn reo-btn-primary reo-btn-sm transition-colors duration-150"
                                        >
                                            Triage
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile / Tablet Card Fallback (< 1024px) --}}
                <div class="lg:hidden divide-y divide-hairline-subtle">
                    @foreach ($protocols as $protocol)
                        <div class="reo-ledger-mobile-card space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-x-2.5 gap-y-1">
                                <span class="reo-code">{{ $protocol->display_code }}</span>
                                <x-ui.status-badge :status="$protocol->status" />
                            </div>

                            <div class="min-w-0 space-y-1">
                                <p class="font-semibold text-ink text-sm leading-snug break-words">
                                    {{ $protocol->study_title }}
                                </p>
                                <p class="text-xs text-ink-muted break-words">
                                    {{ $protocol->researcher?->user?->full_name ?? 'Unknown Researcher' }}
                                    @if ($protocol->researcher?->resolved_college_name)
                                        &middot; {{ $protocol->researcher->resolved_college_name }}
                                    @endif
                                </p>
                            </div>

                            <div class="grid grid-cols-2 gap-3 text-xs p-3 rounded-xl bg-surface-muted/75">
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Official Receipt</span>
                                    <span class="reo-status mt-0.5 {{ $protocol->or_status->value === 'verified' ? 'reo-status-approved' : ($protocol->or_status->value === 'rejected' ? 'reo-status-action' : 'reo-status-triage') }}">
                                        {{ $protocol->or_status->label() }}
                                    </span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">PI CV Verification</span>
                                    <span class="reo-status mt-0.5 {{ $protocol->cv_status === 'valid' ? 'reo-status-approved' : ($protocol->cv_status === 'invalid' ? 'reo-status-action' : 'reo-status-triage') }}">
                                        {{ $protocol->cv_status === 'valid' ? 'Verified' : ($protocol->cv_status === 'invalid' ? 'Invalid' : 'Pending') }}
                                    </span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Fee</span>
                                    <span class="font-medium text-ink reo-tabular block mt-0.5">PHP {{ number_format((float) $protocol->category_fee_snapshot, 2) }}</span>
                                </div>
                                <div class="min-w-0">
                                    <span class="text-ink-muted block">Submitted</span>
                                    <span class="font-medium text-ink reo-tabular block mt-0.5">{{ $protocol->created_at?->format('M d, Y') }}</span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <button
                                    type="button"
                                    @click="openTriage({{ $protocol->id }})"
                                    class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150"
                                >
                                    Open Split Triage
                                </button>
                                <a
                                    href="{{ route('secretariat.protocols.show', $protocol) }}"
                                    class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] transition-colors duration-150"
                                >
                                    Workspace
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($protocols->hasPages())
                    <div class="px-4 py-3 border-t border-hairline-subtle bg-surface-50">
                        {{ $protocols->links() }}
                    </div>
                @endif
            @endif
        </div>

        {{-- Wide Split Triage Drawer (Strict z-50 so confirm-modal at z-[80] always paints cleanly ON TOP) --}}
        <template x-teleport="body">
            <div
                x-show="drawerOpen && active"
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
                aria-labelledby="triage-drawer-title"
            >
                <div
                    x-show="drawerOpen"
                    x-transition:enter="transition-opacity ease-out duration-180"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition-opacity ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="reo-scrim"
                    @click="closeTriage()"
                ></div>

                <aside
                    x-show="drawerOpen"
                    x-transition:enter="transition-transform ease-out duration-200"
                    x-transition:enter-start="translate-x-full"
                    x-transition:enter-end="translate-x-0"
                    x-transition:leave="transition-transform ease-in duration-150"
                    x-transition:leave-start="translate-x-0"
                    x-transition:leave-end="translate-x-full"
                    class="reo-drawer reo-drawer-wide w-full max-w-full sm:max-w-2xl lg:max-w-4xl xl:max-w-[70rem]"
                >
                    {{-- Drawer Header --}}
                    <div class="px-4 sm:px-5 py-4 border-b border-hairline bg-surface-card text-ink space-y-2 shrink-0">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 min-w-0">
                                <span class="reo-code" x-text="active?.display_code"></span>
                                <span class="reo-status reo-status-triage" x-text="active?.status_label"></span>
                                <span class="text-xs text-ink-muted reo-tabular" x-text="active?.submitted_human"></span>
                            </div>
                            <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                                <a
                                    :href="active?.routes?.workspace"
                                    class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] px-2.5 sm:px-3 transition-colors duration-150"
                                    aria-label="Open Full Workspace"
                                    title="Open Full Workspace"
                                >
                                    <svg class="w-4 h-4 shrink-0 sm:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                                    </svg>
                                    <span class="hidden sm:inline">Full Workspace</span>
                                </a>
                                <button type="button" @click="closeTriage()" class="reo-btn-icon transition-colors duration-150" aria-label="Close triage drawer">
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="min-w-0">
                            <h2 id="triage-drawer-title" class="font-heading text-base font-bold text-ink leading-snug break-words" x-text="active?.study_title"></h2>
                            <p class="text-xs text-ink-muted mt-1 break-words">
                                <span class="font-semibold text-ink-secondary" x-text="active?.researcher?.name"></span>
                                <span x-show="active?.researcher?.email" x-transition.opacity.duration.150ms> (<span x-text="active?.researcher?.email"></span>)</span>
                                <span x-show="active?.researcher?.college" x-transition.opacity.duration.150ms> &middot; <span x-text="active?.researcher?.college"></span></span>
                                <span x-show="active?.researcher?.program" x-transition.opacity.duration.150ms> / <span x-text="active?.researcher?.program"></span></span>
                            </p>
                        </div>
                    </div>

                    {{-- Scrollable Split Triage Body --}}
                    <div class="flex-1 overflow-y-auto overscroll-contain p-4 sm:p-5 pb-10 space-y-5 sm:space-y-6 bg-parchment">
                        {{-- Inline Validation / Server Error Callout --}}
                        <div
                            x-show="actionError"
                            x-cloak
                            x-transition:enter="transition ease-out duration-180"
                            x-transition:enter-start="opacity-0 -translate-y-1"
                            x-transition:enter-end="opacity-100 translate-y-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-start="opacity-100 translate-y-0"
                            x-transition:leave-end="opacity-0 -translate-y-1"
                            class="p-3.5 rounded-xl bg-rose-50/85 text-status-action text-sm font-medium flex items-start justify-between gap-3"
                            role="alert"
                        >
                            <div class="flex items-start gap-2.5 min-w-0">
                                <svg class="w-4 h-4 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                                </svg>
                                <span class="break-words" x-text="actionError"></span>
                            </div>
                            <button type="button" @click="actionError = ''" class="text-xs font-bold underline shrink-0 transition-colors duration-150">Dismiss</button>
                        </div>

                        {{-- Side-by-Side OR Verification & CV Verification Split --}}
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                            {{-- LEFT PANEL: Official Receipt Preview & Verification --}}
                            <section class="reo-card flex flex-col">
                                <div class="reo-card-header flex-wrap gap-y-1.5">
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-bold text-ink">1. Official Receipt (OR) Verification</h3>
                                        <p class="text-xs text-ink-muted reo-tabular mt-0.5" x-text="formatCurrency(active?.category_fee)"></p>
                                    </div>
                                    <span class="reo-status shrink-0" :class="orStatusClass(active?.or_status)" x-text="active?.or_status_label"></span>
                                </div>

                                <div class="reo-card-body space-y-4 flex-1 flex flex-col">
                                    {{-- OR Preview Viewport (renders ONLY while drawerOpen && active so zero fetches fire while closed) --}}
                                    <div class="rounded-xl overflow-hidden bg-surface-muted/75">
                                        <template x-if="drawerOpen && active?.or_document">
                                            <div>
                                                <div class="px-3 py-2 border-b border-hairline-subtle bg-surface-card/90 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                    <div class="flex items-center gap-1.5 min-w-0 max-w-full sm:max-w-[14rem]">
                                                        <span class="font-medium text-ink truncate" :title="active.or_document.original_filename" x-text="active.or_document.original_filename"></span>
                                                        <span class="reo-code !text-[10px] !px-1.5 !py-0.5 shrink-0" x-text="'v' + (active.or_document.version || 1)"></span>
                                                    </div>
                                                    <div class="flex items-center gap-3 shrink-0">
                                                        <a :href="active.or_document.preview_url" target="_blank" rel="noopener" class="font-semibold text-crimson hover:underline transition-colors duration-150">Open</a>
                                                        <a :href="active.or_document.download_url" class="font-semibold text-ink-secondary hover:underline transition-colors duration-150">Download</a>
                                                    </div>
                                                </div>

                                                {{-- Image Preview --}}
                                                <template x-if="docPreviewType(active.or_document) === 'image'">
                                                    <div class="p-3 bg-surface-muted space-y-2">
                                                        <button
                                                            type="button"
                                                            @click="openImageLightbox(active.or_document, 'Official Receipt (OR)')"
                                                            class="block w-full rounded-lg overflow-hidden bg-surface-muted cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson"
                                                            title="Click to open Official Receipt larger"
                                                        >
                                                            <img
                                                                :src="drawerOpen && active ? active.or_document.preview_url : ''"
                                                                :alt="'Official Receipt — ' + active.or_document.original_filename"
                                                                width="640"
                                                                height="256"
                                                                class="w-full max-h-64 object-contain rounded-lg bg-surface-muted block"
                                                            >
                                                        </button>
                                                        <div class="flex items-center justify-between gap-2 text-[11px]">
                                                            <span class="text-ink-muted reo-tabular" x-text="(active.or_document.extension || '').toUpperCase() + ' · ' + (active.or_document.human_size || '')"></span>
                                                            <button
                                                                type="button"
                                                                @click="openImageLightbox(active.or_document, 'Official Receipt (OR)')"
                                                                class="inline-flex items-center gap-1 font-semibold text-crimson hover:underline min-h-[32px] px-2 rounded cursor-pointer transition-colors duration-150"
                                                            >
                                                                <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                                                                </svg>
                                                                <span>Open Larger</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- PDF Preview (keyed by id + version so Alpine NEVER keeps a stale iframe) --}}
                                                <template x-if="docPreviewType(active.or_document) === 'pdf'">
                                                    <div>
                                                        <template x-if="!hasPdfError(active.or_document)">
                                                            <template x-for="pdfDoc in [active.or_document]" :key="pdfDoc.id + '-' + pdfDoc.version">
                                                                <iframe
                                                                    :src="drawerOpen && active ? pdfDoc.preview_url : ''"
                                                                    title="Official Receipt PDF Preview"
                                                                    width="640"
                                                                    height="256"
                                                                    x-on:error="markPdfError(pdfDoc)"
                                                                    class="w-full h-64 bg-white block border-0"
                                                                ></iframe>
                                                            </template>
                                                        </template>
                                                        <template x-if="hasPdfError(active.or_document)">
                                                            <div class="h-44 flex flex-col items-center justify-center p-4 text-center gap-2 bg-surface-muted/75">
                                                                <p class="text-xs font-semibold text-ink">Inline PDF preview could not load in this frame.</p>
                                                                <p class="text-[11px] text-ink-muted">Open the Official Receipt in the Full Workspace Viewer or download directly.</p>
                                                                <div class="flex flex-wrap items-center justify-center gap-2 mt-1">
                                                                    <a :href="active.routes.workspace" class="reo-btn reo-btn-primary reo-btn-sm">Open in Workspace Viewer</a>
                                                                    <a :href="active.or_document.download_url" class="reo-btn reo-btn-secondary reo-btn-sm">Download</a>
                                                                </div>
                                                            </div>
                                                        </template>
                                                        <div class="px-3 py-2 border-t border-hairline-subtle bg-surface-card/90 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                                            <span class="text-ink-muted reo-tabular" x-text="'PDF · ' + (active.or_document.human_size || '')"></span>
                                                            <a :href="active.routes.workspace" class="font-semibold text-crimson hover:underline transition-colors duration-150">Open in Workspace Viewer</a>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- Word (.doc / .docx) Clean Summary Card (NEVER triggers iframe file download) --}}
                                                <template x-if="docPreviewType(active.or_document) === 'docx'">
                                                    <div class="p-4 bg-surface-muted/65 space-y-3">
                                                        <div class="flex items-start gap-3">
                                                            <span class="reo-doc-badge reo-doc-word shrink-0 mt-0.5 uppercase" x-text="active.or_document.extension || 'DOCX'"></span>
                                                            <div class="min-w-0 flex-1">
                                                                <p class="text-xs font-semibold text-ink break-words" :title="active.or_document.original_filename" x-text="active.or_document.original_filename"></p>
                                                                <p class="text-[11px] text-ink-muted reo-tabular mt-0.5">
                                                                    Word Document &middot; <span x-text="'v' + (active.or_document.version || 1)"></span> &middot; <span x-text="active.or_document.human_size"></span>
                                                                </p>
                                                                <p class="text-[11px] text-ink-muted mt-1 leading-relaxed">
                                                                    Word documents open cleanly inside the Full Workspace document viewer.
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <a :href="active.routes.workspace" class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[40px] transition-colors duration-150">Preview in Full Workspace</a>
                                                            <a :href="active.or_document.download_url" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[40px] transition-colors duration-150">Download</a>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- Fallback --}}
                                                <template x-if="docPreviewType(active.or_document) === 'download'">
                                                    <div class="h-44 flex flex-col items-center justify-center p-4 text-center gap-2">
                                                        <p class="text-xs text-ink-muted">Inline preview unavailable for this file format.</p>
                                                        <a :href="active.or_document.download_url" class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">Download OR File</a>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="!active?.or_document">
                                            <div class="h-40 flex flex-col items-center justify-center p-4 text-center">
                                                <p class="text-xs font-semibold text-ink-secondary">No Official Receipt file uploaded</p>
                                                <p class="text-xs text-ink-muted mt-1" x-text="Number(active?.category_fee || 0) <= 0 ? 'This category is fee-exempt.' : 'Researcher must upload payment proof or OR receipt.'"></p>
                                            </div>
                                        </template>
                                    </div>

                                    <template x-if="active?.or_rejection_remarks">
                                        <div class="p-3 rounded-xl bg-rose-50/80 text-xs text-status-action flex items-start gap-2.5">
                                            <svg class="w-4 h-4 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                            </svg>
                                            <div class="min-w-0">
                                                <span class="font-bold uppercase tracking-wider">Previous OR Rejection</span>
                                                <p class="mt-0.5 break-words" x-text="active.or_rejection_remarks"></p>
                                            </div>
                                        </div>
                                    </template>

                                    {{-- OR Verification Controls --}}
                                    <div class="space-y-3 mt-auto">
                                        <div>
                                            <label for="triage-or-number" class="reo-label">Official Receipt Number</label>
                                            <input
                                                id="triage-or-number"
                                                type="text"
                                                x-model="orNumberInput"
                                                placeholder="Enter or confirm OR number"
                                                class="reo-input reo-tabular"
                                            >
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                @click="verifyOr()"
                                                :disabled="busyAction !== null"
                                                class="reo-btn reo-btn-success reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150"
                                            >
                                                <span x-show="busyAction === 'verify_or'" x-transition.opacity.duration.150ms class="reo-spinner" aria-hidden="true"></span>
                                                <span x-text="active?.or_status === 'verified' ? 'Re-confirm OR Verified' : 'Verify OR'"></span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="showRejectOr = !showRejectOr"
                                                :disabled="busyAction !== null"
                                                class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] text-status-action transition-colors duration-150"
                                            >
                                                Reject OR
                                            </button>
                                        </div>

                                        <div
                                            x-show="showRejectOr"
                                            x-cloak
                                            x-transition:enter="transition ease-out duration-180"
                                            x-transition:enter-start="opacity-0 -translate-y-1"
                                            x-transition:enter-end="opacity-100 translate-y-0"
                                            x-transition:leave="transition ease-in duration-150"
                                            x-transition:leave-start="opacity-100 translate-y-0"
                                            x-transition:leave-end="opacity-0 -translate-y-1"
                                            class="pt-3 border-t border-hairline-subtle space-y-2.5"
                                        >
                                            <label for="triage-reject-or-remarks" class="reo-label">OR Rejection Remarks (Required)</label>
                                            <textarea
                                                id="triage-reject-or-remarks"
                                                rows="2"
                                                x-model="rejectOrRemarks"
                                                placeholder="Explain unreadable image, incorrect fee amount, or mismatched OR number..."
                                                class="reo-textarea min-h-[72px]"
                                            ></textarea>
                                            <button
                                                type="button"
                                                @click="rejectOr()"
                                                :disabled="busyAction !== null"
                                                class="reo-btn reo-btn-danger reo-btn-sm w-full min-h-[44px] transition-colors duration-150"
                                            >
                                                <span x-show="busyAction === 'reject_or'" x-transition.opacity.duration.150ms class="reo-spinner" aria-hidden="true"></span>
                                                <span>Confirm OR Rejection</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            {{-- RIGHT PANEL: Investigator CV Preview & Classification Check --}}
                            <section class="reo-card flex flex-col">
                                <div class="reo-card-header flex-wrap gap-y-1.5">
                                    <div class="min-w-0">
                                        <h3 class="text-sm font-bold text-ink">2. Principal Investigator CV Check</h3>
                                        <p class="text-xs text-ink-muted break-words sm:truncate mt-0.5">
                                            <span x-text="active?.project_type"></span> &middot; <span x-text="active?.category_name"></span>
                                        </p>
                                    </div>
                                    <span class="reo-status shrink-0" :class="cvStatusClass(active?.cv_status)" x-text="cvStatusLabel(active?.cv_status)"></span>
                                </div>

                                <div class="reo-card-body space-y-4 flex-1 flex flex-col">
                                    {{-- CV Preview Viewport (renders ONLY while drawerOpen && active so zero fetches fire while closed) --}}
                                    <div class="rounded-xl overflow-hidden bg-surface-muted/75">
                                        <template x-if="drawerOpen && active?.cv_document">
                                            <div>
                                                <div class="px-3 py-2 border-b border-hairline-subtle bg-surface-card/90 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                    <div class="flex items-center gap-1.5 min-w-0 max-w-full sm:max-w-[14rem]">
                                                        <span class="font-medium text-ink truncate" :title="active.cv_document.original_filename" x-text="active.cv_document.original_filename"></span>
                                                        <span class="reo-code !text-[10px] !px-1.5 !py-0.5 shrink-0" x-text="'v' + (active.cv_document.version || 1)"></span>
                                                    </div>
                                                    <div class="flex items-center gap-3 shrink-0">
                                                        <a :href="active.cv_document.preview_url" target="_blank" rel="noopener" class="font-semibold text-crimson hover:underline transition-colors duration-150">Open</a>
                                                        <a :href="active.cv_document.download_url" class="font-semibold text-ink-secondary hover:underline transition-colors duration-150">Download</a>
                                                    </div>
                                                </div>

                                                {{-- Image Preview --}}
                                                <template x-if="docPreviewType(active.cv_document) === 'image'">
                                                    <div class="p-3 bg-surface-muted space-y-2">
                                                        <button
                                                            type="button"
                                                            @click="openImageLightbox(active.cv_document, 'Principal Investigator CV')"
                                                            class="block w-full rounded-lg overflow-hidden bg-surface-muted cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson"
                                                            title="Click to open CV image larger"
                                                        >
                                                            <img
                                                                :src="drawerOpen && active ? active.cv_document.preview_url : ''"
                                                                :alt="'Investigator CV — ' + active.cv_document.original_filename"
                                                                width="640"
                                                                height="256"
                                                                class="w-full max-h-64 object-contain rounded-lg bg-surface-muted block"
                                                            >
                                                        </button>
                                                        <div class="flex items-center justify-between gap-2 text-[11px]">
                                                            <span class="text-ink-muted reo-tabular" x-text="(active.cv_document.extension || '').toUpperCase() + ' · ' + (active.cv_document.human_size || '')"></span>
                                                            <button
                                                                type="button"
                                                                @click="openImageLightbox(active.cv_document, 'Principal Investigator CV')"
                                                                class="inline-flex items-center gap-1 font-semibold text-crimson hover:underline min-h-[32px] px-2 rounded cursor-pointer transition-colors duration-150"
                                                            >
                                                                <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15" />
                                                                </svg>
                                                                <span>Open Larger</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- PDF Preview (keyed by id + version so Alpine NEVER keeps a stale iframe) --}}
                                                <template x-if="docPreviewType(active.cv_document) === 'pdf'">
                                                    <div>
                                                        <template x-if="!hasPdfError(active.cv_document)">
                                                            <template x-for="pdfDoc in [active.cv_document]" :key="pdfDoc.id + '-' + pdfDoc.version">
                                                                <iframe
                                                                    :src="drawerOpen && active ? pdfDoc.preview_url : ''"
                                                                    title="Investigator CV PDF Preview"
                                                                    width="640"
                                                                    height="256"
                                                                    x-on:error="markPdfError(pdfDoc)"
                                                                    class="w-full h-64 bg-white block border-0"
                                                                ></iframe>
                                                            </template>
                                                        </template>
                                                        <template x-if="hasPdfError(active.cv_document)">
                                                            <div class="h-44 flex flex-col items-center justify-center p-4 text-center gap-2 bg-surface-muted/75">
                                                                <p class="text-xs font-semibold text-ink">Inline PDF preview could not load in this frame.</p>
                                                                <p class="text-[11px] text-ink-muted">Open the CV in the Full Workspace Viewer or download directly.</p>
                                                                <div class="flex flex-wrap items-center justify-center gap-2 mt-1">
                                                                    <a :href="active.routes.workspace" class="reo-btn reo-btn-primary reo-btn-sm">Open in Workspace Viewer</a>
                                                                    <a :href="active.cv_document.download_url" class="reo-btn reo-btn-secondary reo-btn-sm">Download</a>
                                                                </div>
                                                            </div>
                                                        </template>
                                                        <div class="px-3 py-2 border-t border-hairline-subtle bg-surface-card/90 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                                                            <span class="text-ink-muted reo-tabular" x-text="'PDF · ' + (active.cv_document.human_size || '')"></span>
                                                            <a :href="active.routes.workspace" class="font-semibold text-crimson hover:underline transition-colors duration-150">Open in Workspace Viewer</a>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- Word (.doc / .docx) Clean Summary Card (NEVER triggers iframe file download) --}}
                                                <template x-if="docPreviewType(active.cv_document) === 'docx'">
                                                    <div class="p-4 bg-surface-muted/65 space-y-3">
                                                        <div class="flex items-start gap-3">
                                                            <span class="reo-doc-badge reo-doc-word shrink-0 mt-0.5 uppercase" x-text="active.cv_document.extension || 'DOCX'"></span>
                                                            <div class="min-w-0 flex-1">
                                                                <p class="text-xs font-semibold text-ink break-words" :title="active.cv_document.original_filename" x-text="active.cv_document.original_filename"></p>
                                                                <p class="text-[11px] text-ink-muted reo-tabular mt-0.5">
                                                                    Word Document &middot; <span x-text="'v' + (active.cv_document.version || 1)"></span> &middot; <span x-text="active.cv_document.human_size"></span>
                                                                </p>
                                                                <p class="text-[11px] text-ink-muted mt-1 leading-relaxed">
                                                                    Word documents open cleanly inside the Full Workspace document viewer.
                                                                </p>
                                                            </div>
                                                        </div>
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <a :href="active.routes.workspace" class="reo-btn reo-btn-primary reo-btn-sm flex-1 min-h-[40px] transition-colors duration-150">Preview in Full Workspace</a>
                                                            <a :href="active.cv_document.download_url" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[40px] transition-colors duration-150">Download</a>
                                                        </div>
                                                    </div>
                                                </template>

                                                {{-- Fallback --}}
                                                <template x-if="docPreviewType(active.cv_document) === 'download'">
                                                    <div class="h-44 flex flex-col items-center justify-center p-4 text-center gap-2">
                                                        <p class="text-xs text-ink-muted">Inline preview unavailable for this file format.</p>
                                                        <a :href="active.cv_document.download_url" class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">Download CV File</a>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="!active?.cv_document">
                                            <div class="h-40 flex flex-col items-center justify-center p-4 text-center">
                                                <p class="text-xs font-semibold text-ink-secondary">No Curriculum Vitae document detected</p>
                                                <p class="text-xs text-ink-muted mt-1">Verify PI credentials in the uploaded files checklist below.</p>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="grid grid-cols-2 gap-3 text-xs bg-surface-muted/75 p-3 rounded-xl">
                                        <div class="min-w-0">
                                            <span class="text-ink-muted block">Research Type</span>
                                            <span class="font-semibold text-ink break-words block mt-0.5" x-text="active?.research_type || 'Unspecified'"></span>
                                        </div>
                                        <div class="min-w-0">
                                            <span class="text-ink-muted block">Adviser</span>
                                            <span class="font-semibold text-ink break-words block mt-0.5" x-text="active?.adviser_name || 'None declared'"></span>
                                        </div>
                                    </div>

                                    <template x-if="active?.cv_remarks">
                                        <div class="p-3 rounded-xl bg-rose-50/80 text-xs text-status-action flex items-start gap-2.5">
                                            <svg class="w-4 h-4 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                                            </svg>
                                            <div class="min-w-0">
                                                <span class="font-bold uppercase tracking-wider">Previous CV Flag</span>
                                                <p class="mt-0.5 break-words" x-text="active.cv_remarks"></p>
                                            </div>
                                        </div>
                                    </template>

                                    {{-- CV Verification Controls --}}
                                    <div class="space-y-3 mt-auto">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                @click="verifyCv()"
                                                :disabled="busyAction !== null"
                                                class="reo-btn reo-btn-success reo-btn-sm flex-1 min-h-[44px] transition-colors duration-150"
                                            >
                                                <span x-show="busyAction === 'verify_cv'" x-transition.opacity.duration.150ms class="reo-spinner" aria-hidden="true"></span>
                                                <span x-text="active?.cv_status === 'valid' ? 'CV Verified' : 'Verify CV'"></span>
                                            </button>
                                            <button
                                                type="button"
                                                @click="showInvalidateCv = !showInvalidateCv"
                                                :disabled="busyAction !== null"
                                                class="reo-btn reo-btn-secondary reo-btn-sm min-h-[44px] text-status-action transition-colors duration-150"
                                            >
                                                Invalidate CV
                                            </button>
                                        </div>

                                        <div
                                            x-show="showInvalidateCv"
                                            x-cloak
                                            x-transition:enter="transition ease-out duration-180"
                                            x-transition:enter-start="opacity-0 -translate-y-1"
                                            x-transition:enter-end="opacity-100 translate-y-0"
                                            x-transition:leave="transition ease-in duration-150"
                                            x-transition:leave-start="opacity-100 translate-y-0"
                                            x-transition:leave-end="opacity-0 -translate-y-1"
                                            class="pt-3 border-t border-hairline-subtle space-y-2.5"
                                        >
                                            <label for="triage-invalidate-cv-remarks" class="reo-label">CV Invalidation Remarks (Required)</label>
                                            <textarea
                                                id="triage-invalidate-cv-remarks"
                                                rows="2"
                                                x-model="invalidateCvRemarks"
                                                placeholder="Describe classification discrepancy (e.g. faculty/funded project declared as student requirement)..."
                                                class="reo-textarea min-h-[72px]"
                                            ></textarea>
                                            <button
                                                type="button"
                                                @click="invalidateCv()"
                                                :disabled="busyAction !== null"
                                                class="reo-btn reo-btn-danger reo-btn-sm w-full min-h-[44px] transition-colors duration-150"
                                            >
                                                <span x-show="busyAction === 'invalidate_cv'" x-transition.opacity.duration.150ms class="reo-spinner" aria-hidden="true"></span>
                                                <span>Confirm CV Invalidation</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>

                        {{-- 3. Uploaded Requirements Checklist & Inline Quick Preview --}}
                        <section class="reo-card">
                            <div class="reo-card-header flex-wrap gap-y-1.5">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-bold text-ink">3. Compliance Dossier Checklist</h3>
                                    <p class="text-xs text-ink-muted mt-0.5">Verify all mandatory files before approving intake or mark missing requirements to return.</p>
                                </div>
                                <span class="text-xs font-semibold text-ink-muted reo-tabular shrink-0" x-text="(active?.documents?.length || 0) + ' files uploaded'"></span>
                            </div>
                            <div class="reo-card-body space-y-4">
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                                    <template x-for="req in requirements" :key="req.id">
                                        <div class="flex items-start sm:items-center justify-between gap-2.5 px-3.5 py-2.5 rounded-xl bg-surface-muted/75 text-xs">
                                            <div class="min-w-0">
                                                <span class="font-medium text-ink block leading-snug break-words" :title="req.name" x-text="req.name"></span>
                                                <span class="text-ink-muted block mt-0.5" x-text="req.is_mandatory ? 'Mandatory (' + req.file_type + ')' : 'Optional (' + req.file_type + ')'"></span>
                                            </div>
                                            <span
                                                class="reo-status shrink-0"
                                                :class="isRequirementPresent(req.id) ? 'reo-status-approved' : (req.is_mandatory ? 'reo-status-action' : 'reo-status-neutral')"
                                                x-text="isRequirementPresent(req.id) ? 'Present' : 'Missing'"
                                            ></span>
                                        </div>
                                    </template>
                                </div>

                                {{-- All Uploaded Files Quick Inspector --}}
                                <div class="pt-3 border-t border-hairline-subtle space-y-2.5">
                                    <p class="text-xs font-bold uppercase tracking-wider text-ink-muted">Uploaded Dossier Files</p>
                                    <div class="flex flex-wrap gap-2">
                                        <template x-for="doc in (active?.documents || [])" :key="doc.id">
                                            <button
                                                type="button"
                                                @click="previewDoc = (previewDoc && previewDoc.id === doc.id) ? null : doc"
                                                class="inline-flex items-center gap-2 min-h-[38px] px-3 py-1.5 rounded-lg text-xs font-medium transition-colors duration-150"
                                                :class="previewDoc && previewDoc.id === doc.id ? 'bg-crimson-50 text-crimson ring-1 ring-crimson/30' : 'bg-surface-muted/80 text-ink hover:bg-surface-subtle'"
                                            >
                                                <span class="uppercase font-bold text-[10px] shrink-0" x-text="doc.extension"></span>
                                                <span class="truncate max-w-[13rem]" :title="doc.original_filename" x-text="doc.slot_label || doc.original_filename"></span>
                                            </button>
                                        </template>
                                    </div>

                                    <template x-if="drawerOpen && active && previewDoc">
                                        <div class="mt-3 rounded-xl overflow-hidden bg-surface-muted/75">
                                            <div class="px-3.5 py-2.5 border-b border-hairline-subtle bg-surface-card/90 flex flex-wrap items-center justify-between gap-2 text-xs">
                                                <span class="font-semibold text-ink break-words sm:truncate min-w-0" x-text="previewDoc.original_filename + ' (v' + (previewDoc.version || 1) + ' · ' + previewDoc.human_size + ')'"></span>
                                                <div class="flex items-center gap-3 shrink-0">
                                                    <a :href="previewDoc.preview_url" target="_blank" rel="noopener" class="font-semibold text-crimson hover:underline transition-colors duration-150">Open Tab</a>
                                                    <a :href="previewDoc.download_url" class="font-semibold text-ink-secondary hover:underline transition-colors duration-150">Download</a>
                                                    <button type="button" @click="previewDoc = null" class="font-semibold text-ink-muted hover:text-ink transition-colors duration-150">Close</button>
                                                </div>
                                            </div>
                                            <template x-if="docPreviewType(previewDoc) === 'pdf'">
                                                <div>
                                                    <template x-if="!hasPdfError(previewDoc)">
                                                        <template x-for="pdfDoc in [previewDoc]" :key="pdfDoc.id + '-' + pdfDoc.version">
                                                            <iframe
                                                                :src="drawerOpen && active ? pdfDoc.preview_url : ''"
                                                                title="Document Quick Preview"
                                                                width="720"
                                                                height="320"
                                                                x-on:error="markPdfError(pdfDoc)"
                                                                class="w-full h-80 bg-white block border-0"
                                                            ></iframe>
                                                        </template>
                                                    </template>
                                                    <template x-if="hasPdfError(previewDoc)">
                                                        <div class="p-6 text-center space-y-2">
                                                            <p class="text-xs font-semibold text-ink">Inline PDF preview could not load in this frame.</p>
                                                            <div class="flex flex-wrap items-center justify-center gap-2">
                                                                <a :href="active.routes.workspace" class="reo-btn reo-btn-primary reo-btn-sm">Open in Workspace Viewer</a>
                                                                <a :href="previewDoc.download_url" class="reo-btn reo-btn-secondary reo-btn-sm">Download</a>
                                                            </div>
                                                        </div>
                                                    </template>
                                                    <div class="px-3.5 py-2 border-t border-hairline-subtle bg-surface-card/90 flex items-center justify-between text-[11px]">
                                                        <span class="text-ink-muted reo-tabular" x-text="'PDF · ' + (previewDoc.human_size || '')"></span>
                                                        <a :href="active.routes.workspace" class="font-semibold text-crimson hover:underline">Open in Workspace Viewer</a>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="docPreviewType(previewDoc) === 'image'">
                                                <div class="p-3 bg-surface-muted space-y-2">
                                                    <button
                                                        type="button"
                                                        @click="openImageLightbox(previewDoc, previewDoc.slot_label || previewDoc.original_filename)"
                                                        class="block w-full rounded-lg overflow-hidden bg-surface-muted cursor-pointer"
                                                    >
                                                        <img
                                                            :src="drawerOpen && active ? previewDoc.preview_url : ''"
                                                            :alt="previewDoc.original_filename"
                                                            width="720"
                                                            height="320"
                                                            class="w-full max-h-80 object-contain rounded-lg bg-surface-muted block"
                                                        >
                                                    </button>
                                                    <div class="flex justify-end">
                                                        <button
                                                            type="button"
                                                            @click="openImageLightbox(previewDoc, previewDoc.slot_label || previewDoc.original_filename)"
                                                            class="text-xs font-semibold text-crimson hover:underline cursor-pointer"
                                                        >
                                                            Open Larger
                                                        </button>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="docPreviewType(previewDoc) === 'docx'">
                                                <div class="p-4 bg-surface-muted/65 space-y-3">
                                                    <div class="flex items-start gap-3">
                                                        <span class="reo-doc-badge reo-doc-word shrink-0 mt-0.5 uppercase" x-text="previewDoc.extension || 'DOCX'"></span>
                                                        <div class="min-w-0 flex-1">
                                                            <p class="text-xs font-semibold text-ink break-words" x-text="previewDoc.original_filename"></p>
                                                            <p class="text-[11px] text-ink-muted reo-tabular mt-0.5">
                                                                Word Document &middot; <span x-text="'v' + (previewDoc.version || 1)"></span> &middot; <span x-text="previewDoc.human_size"></span>
                                                            </p>
                                                        </div>
                                                    </div>
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <a :href="active.routes.workspace" class="reo-btn reo-btn-primary reo-btn-sm min-h-[40px] transition-colors duration-150">Preview in Full Workspace</a>
                                                        <a :href="previewDoc.download_url" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[40px] transition-colors duration-150">Download</a>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="docPreviewType(previewDoc) === 'download'">
                                                <div class="p-6 text-center space-y-2">
                                                    <p class="text-xs text-ink-muted">Direct browser preview is not supported for this document type.</p>
                                                    <a :href="previewDoc.download_url" class="reo-btn reo-btn-secondary reo-btn-sm transition-colors duration-150">Download Document</a>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </section>

                        {{-- 4. Intake Disposition Actions (Approve & Schedule Hardcopy OR Return Incomplete) --}}
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                            {{-- Approve Intake & Schedule Hardcopy --}}
                            <section class="reo-card">
                                <div class="reo-card-header flex-wrap gap-y-1.5">
                                    <h3 class="text-sm font-bold text-ink">Approve Intake &amp; Schedule Hardcopy</h3>
                                    <span class="reo-status shrink-0" :class="active?.can_approve_intake ? 'reo-status-approved' : 'reo-status-triage'" x-text="active?.can_approve_intake ? 'Ready' : 'Checks Needed'"></span>
                                </div>
                                <div class="reo-card-body space-y-3.5">
                                    {{-- Inline OR & CV Readiness Pill Row --}}
                                    <div class="flex flex-wrap items-center gap-2" role="status" aria-label="Intake verification readiness">
                                        <span
                                            class="reo-status !text-[11px]"
                                            :class="active?.or_status === 'verified' ? 'reo-status-approved' : (active?.or_status === 'rejected' ? 'reo-status-action' : 'reo-status-triage')"
                                            x-text="active?.or_status === 'verified' ? 'OR Verified ✓' : (active?.or_status === 'rejected' ? 'OR Rejected' : 'OR Pending')"
                                        ></span>
                                        <span class="text-xs text-ink-muted" aria-hidden="true">&middot;</span>
                                        <span
                                            class="reo-status !text-[11px]"
                                            :class="(active?.cv_status === 'valid' || active?.cv_status === 'verified') ? 'reo-status-approved' : (active?.cv_status === 'invalid' ? 'reo-status-action' : 'reo-status-triage')"
                                            x-text="(active?.cv_status === 'valid' || active?.cv_status === 'verified') ? 'CV Verified ✓' : (active?.cv_status === 'invalid' ? 'CV Invalid' : 'CV Pending')"
                                        ></span>
                                    </div>

                                    <div
                                        x-show="!active?.can_approve_intake"
                                        x-transition:enter="transition ease-out duration-150"
                                        x-transition:enter-start="opacity-0"
                                        x-transition:enter-end="opacity-100"
                                        x-transition:leave="transition ease-in duration-150"
                                        x-transition:leave-start="opacity-100"
                                        x-transition:leave-end="opacity-0"
                                        class="p-3 rounded-xl bg-amber-50/80 text-xs text-ink-secondary flex items-start gap-2.5"
                                    >
                                        <svg class="w-4 h-4 text-status-triage shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" />
                                        </svg>
                                        <span class="leading-relaxed">Verify both the Official Receipt (OR) and Principal Investigator Curriculum Vitae (CV) above before approving intake and scheduling hardcopy submission.</span>
                                    </div>
                                    <div>
                                        <label for="triage-appointment-date" class="reo-label">Hardcopy Drop-Off Schedule (Optional)</label>
                                        <input
                                            id="triage-appointment-date"
                                            type="date"
                                            x-model="appointmentDate"
                                            min="{{ now()->toDateString() }}"
                                            class="reo-input reo-tabular"
                                        >
                                    </div>
                                    <div>
                                        <label for="triage-approve-notes" class="reo-label">Hardcopy Instructions / Notes (Optional)</label>
                                        <textarea
                                            id="triage-approve-notes"
                                            rows="3"
                                            x-model="approveNotes"
                                            placeholder="Specify folder color, required printed copies, or office drop-off window..."
                                            class="reo-textarea"
                                        ></textarea>
                                    </div>
                                    <button
                                        type="button"
                                        @click="approveIntake()"
                                        :disabled="busyAction !== null || !active?.can_approve_intake"
                                        class="reo-btn reo-btn-primary w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                    >
                                        <span x-show="busyAction === 'approve_intake'" x-transition.opacity.duration.150ms class="reo-spinner shrink-0" aria-hidden="true"></span>
                                        <span>Approve Intake &amp; Move to Hardcopy Queue</span>
                                    </button>
                                </div>
                            </section>

                            {{-- Return Incomplete --}}
                            <section class="reo-card">
                                <div class="reo-card-header flex-wrap gap-y-1.5">
                                    <h3 class="text-sm font-bold text-ink">Return Incomplete to Researcher</h3>
                                    <span class="reo-status reo-status-action shrink-0">Deficiency Notice</span>
                                </div>
                                <div class="reo-card-body space-y-3.5">
                                    <div>
                                        <span class="reo-label">Flag Missing / Deficient Requirements</span>
                                        <div class="max-h-40 overflow-y-auto overscroll-contain rounded-xl p-3 space-y-2 bg-surface-muted/75">
                                            <template x-for="req in requirements" :key="'miss-' + req.id">
                                                <label class="flex items-start gap-2.5 text-xs text-ink-secondary cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        :value="req.id"
                                                        x-model.number="missingRequirementIds"
                                                        class="mt-0.5 rounded border-hairline-strong text-crimson focus:ring-crimson"
                                                    >
                                                    <span class="leading-snug break-words" x-text="req.name"></span>
                                                </label>
                                            </template>
                                        </div>
                                    </div>
                                    <div>
                                        <label for="triage-incomplete-msg" class="reo-label">Required Action Instructions</label>
                                        <textarea
                                            id="triage-incomplete-msg"
                                            rows="3"
                                            x-model="incompleteMessage"
                                            placeholder="State clearly which documents need correction, signatures, or re-upload..."
                                            class="reo-textarea"
                                        ></textarea>
                                    </div>
                                    <button
                                        type="button"
                                        @click="flagIncomplete()"
                                        :disabled="busyAction !== null"
                                        class="reo-btn reo-btn-danger w-full min-h-[44px] !whitespace-normal text-center leading-snug py-2.5 transition-colors duration-150"
                                    >
                                        <span x-show="busyAction === 'flag_incomplete'" x-transition.opacity.duration.150ms class="reo-spinner shrink-0" aria-hidden="true"></span>
                                        <span>Return Incomplete &amp; Notify Researcher</span>
                                    </button>
                                </div>
                            </section>
                        </div>

                        {{-- Recent Feedback Trail (Collapsible) --}}
                        <section
                            x-data="{ openFeedback: false }"
                            x-show="(active?.feedbacks || []).length > 0"
                            x-transition.opacity.duration.150ms
                            class="reo-card overflow-hidden"
                        >
                            <button
                                type="button"
                                @click="openFeedback = !openFeedback"
                                class="w-full min-h-[44px] px-4 sm:px-5 py-3.5 flex items-center justify-between text-left hover:bg-surface-50 transition-colors duration-150"
                            >
                                <span class="text-xs font-bold uppercase tracking-wider text-ink-muted">
                                    Recent Intake Communications (<span class="reo-tabular" x-text="(active?.feedbacks || []).length"></span>)
                                </span>
                                <svg class="w-4 h-4 text-ink-muted transition-transform duration-150 shrink-0" :class="openFeedback ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>
                            <div
                                x-show="openFeedback"
                                x-cloak
                                x-transition:enter="transition ease-out duration-180"
                                x-transition:enter-start="opacity-0 -translate-y-1"
                                x-transition:enter-end="opacity-100 translate-y-0"
                                x-transition:leave="transition ease-in duration-150"
                                x-transition:leave-start="opacity-100 translate-y-0"
                                x-transition:leave-end="opacity-0 -translate-y-1"
                                class="px-4 sm:px-5 pb-4 divide-y divide-hairline-subtle border-t border-hairline-subtle"
                            >
                                <template x-for="fb in (active?.feedbacks || [])" :key="fb.id">
                                    <div class="py-2.5 text-xs space-y-1">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="font-semibold text-ink" x-text="fb.author"></span>
                                            <span class="text-ink-muted reo-tabular" x-text="fb.created_at"></span>
                                        </div>
                                        <p class="text-ink-secondary whitespace-pre-line break-words" x-text="fb.message"></p>
                                    </div>
                                </template>
                            </div>
                        </section>
                    </div>
                </aside>
            </div>
        </template>

        {{-- Full-Size Image Lightbox (z-[60], strictly below confirm modal z-[80]) --}}
        <template x-teleport="body">
            <div
                x-show="lightboxImage"
                x-cloak
                x-transition:enter="transition-opacity ease-out duration-150"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition-opacity ease-in duration-120"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                class="fixed inset-0 z-[60] flex items-center justify-center p-4 sm:p-6 bg-black/75"
                role="dialog"
                aria-modal="true"
                aria-label="Full-size image preview"
                @click.self="closeImageLightbox()"
            >
                <div class="bg-surface-card rounded-2xl shadow-2xl max-w-5xl w-full max-h-[90dvh] flex flex-col overflow-hidden">
                    <div class="px-4 py-3 border-b border-hairline flex flex-wrap items-center justify-between gap-2 bg-surface-card">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-ink truncate" x-text="lightboxImage?.title"></p>
                            <p class="text-xs text-ink-muted truncate reo-tabular" x-text="(lightboxImage?.filename || '') + ' · v' + (lightboxImage?.version || 1) + (lightboxImage?.human_size ? ' · ' + lightboxImage.human_size : '')"></p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a :href="lightboxImage?.url" target="_blank" rel="noopener" class="reo-btn reo-btn-secondary reo-btn-sm min-h-[40px]">Open Tab</a>
                            <a :href="lightboxImage?.download_url" class="reo-btn reo-btn-primary reo-btn-sm min-h-[40px]">Download</a>
                            <button type="button" @click="closeImageLightbox()" class="reo-btn-icon" aria-label="Close image preview">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="p-4 bg-surface-muted flex-1 overflow-auto flex items-center justify-center">
                        <template x-if="lightboxImage">
                            <img
                                :src="lightboxImage.url"
                                :alt="lightboxImage.filename"
                                class="max-w-full max-h-[75dvh] object-contain rounded-lg block"
                            >
                        </template>
                    </div>
                </div>
            </div>
        </template>
    </div>
</x-layouts.app>
