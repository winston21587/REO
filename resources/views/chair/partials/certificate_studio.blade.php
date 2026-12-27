@php
    $canIssueCert = (bool) ($certificateStudio['can_issue'] ?? false);
    $existingCerts = $certificateStudio['existing_certificates'] ?? [];
    $existingCovers = $certificateStudio['existing_cover_letters'] ?? [];

    $pathwayTitles = [
        'exempt' => 'Certificate of Exemption from Ethics Review',
        'expedited' => 'Certificate of Ethical Clearance (Expedited Review)',
        'full_board' => 'Certificate of Ethical Clearance (Full Board Review)',
    ];
@endphp

<section
    id="panel-certificate-studio"
    x-data="{
        pathway: @js(old('review_type', $certificateStudio['template_pathway'] ?? 'expedited')),
        pathwayTitles: @js($pathwayTitles),
        get activeTitle() {
            return this.pathwayTitles[this.pathway] || 'Certificate of Ethical Clearance';
        }
    }"
    class="reo-card overflow-hidden"
>
    <div class="reo-card-header flex-wrap {{ $canIssueCert ? 'bg-emerald-50/75' : '' }}">
        <div class="min-w-0">
            <h3 class="text-sm font-bold text-ink">Step E: Clearance Certificate Issuance Studio</h3>
            <p class="text-xs text-ink-muted mt-0.5" x-text="activeTitle"></p>
        </div>
        <span class="reo-status {{ $canIssueCert ? 'reo-status-approved' : 'reo-status-neutral' }} shrink-0">
            {{ $canIssueCert ? 'Ready to Seal' : 'Requires Approved Verdict' }}
        </span>
    </div>

    <div class="reo-card-body space-y-5">
        {{-- Issued Clearance Package Downloads --}}
        @if (! empty($existingCerts) || ! empty($existingCovers))
            <div class="rounded-xl bg-emerald-50/75 p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-status-approved">
                        Issued Clearance Package Documents
                    </span>
                    @if ($protocol->reoc_code)
                        <span class="reo-code">{{ $protocol->reoc_code }}</span>
                    @endif
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach ($existingCerts as $cert)
                        <div class="bg-surface-card rounded-lg p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <p class="font-bold text-ink break-words sm:truncate" title="{{ $cert['original_filename'] }}">
                                    Clearance Certificate (v{{ $cert['version'] }})
                                </p>
                                <p class="text-ink-muted break-words sm:truncate">{{ $cert['original_filename'] }}</p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <a href="{{ $cert['preview_url'] }}" target="_blank" rel="noopener" class="reo-btn reo-btn-secondary reo-btn-sm flex-1 sm:flex-none">Preview</a>
                                <a href="{{ $cert['download_url'] }}" class="reo-btn reo-btn-success reo-btn-sm flex-1 sm:flex-none">Download</a>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($existingCovers as $cover)
                        <div class="bg-surface-card rounded-lg p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                            <div class="min-w-0">
                                <p class="font-bold text-ink break-words sm:truncate" title="{{ $cover['original_filename'] }}">
                                    Official Cover Letter (v{{ $cover['version'] }})
                                </p>
                                <p class="text-ink-muted break-words sm:truncate">{{ $cover['original_filename'] }}</p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <a href="{{ $cover['preview_url'] }}" target="_blank" rel="noopener" class="reo-btn reo-btn-secondary reo-btn-sm flex-1 sm:flex-none">Preview</a>
                                <a href="{{ $cover['download_url'] }}" class="reo-btn reo-btn-primary reo-btn-sm flex-1 sm:flex-none">Download</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if (! $canIssueCert)
            <div class="p-4 rounded-xl bg-surface-muted/75 text-xs text-ink-secondary space-y-1">
                <p class="font-semibold text-ink">Clearance issuance is locked until protocol approval.</p>
                <p>Issue an <strong>Approved</strong> final ethical verdict in Step C above to unlock official Cover Letter and Clearance Certificate sealing for the Exempt, Expedited, or Full Board pathway.</p>
            </div>
        @else
            <form
                method="POST"
                action="{{ route('chair.protocols.certificate', $protocol) }}"
                class="space-y-4"
                @submit.prevent="window.reoConfirm({
                    title: 'Generate & Seal Clearance Package',
                    message: 'Issue the official Cover Letter and ' + activeTitle + ' and release them to the Principal Investigator?',
                    confirmText: 'Generate & Seal',
                    variant: 'success'
                }).then(ok => { if (ok) $el.submit(); })"
            >
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div>
                        <label for="cert-pathway" class="reo-label">Certificate Template Pathway</label>
                        <select id="cert-pathway" name="review_type" x-model="pathway" class="reo-select">
                            @foreach ($reviewTypeOptions as $rtOpt)
                                <option value="{{ $rtOpt->value }}">{{ $rtOpt->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="cert-reoc-code" class="reo-label">REO Clearance Code</label>
                        <input
                            id="cert-reoc-code"
                            type="text"
                            name="reoc_code"
                            value="{{ old('reoc_code', $certificateStudio['reoc_code'] ?? '') }}"
                            required
                            class="reo-input font-mono reo-tabular"
                        >
                        @error('reoc_code')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="cert-version" class="reo-label">Protocol Version</label>
                        <input
                            id="cert-version"
                            type="text"
                            name="protocol_version"
                            value="{{ old('protocol_version', $certificateStudio['protocol_version'] ?? 'Version 1') }}"
                            class="reo-input"
                        >
                    </div>

                    <div class="md:col-span-2 lg:col-span-3">
                        <label for="cert-study-title" class="reo-label">Official Study Title</label>
                        <input
                            id="cert-study-title"
                            type="text"
                            name="study_title"
                            value="{{ old('study_title', $certificateStudio['study_title'] ?? $protocol->study_title) }}"
                            required
                            class="reo-input"
                        >
                    </div>

                    <div class="md:col-span-2 lg:col-span-3">
                        <label for="cert-researchers" class="reo-label">Principal Investigator / Research Team Names</label>
                        <input
                            id="cert-researchers"
                            type="text"
                            name="researcher_names"
                            value="{{ old('researcher_names', $certificateStudio['researcher_names'] ?? '') }}"
                            required
                            class="reo-input"
                        >
                    </div>

                    <div>
                        <label for="cert-approved-at" class="reo-label">Date of Approval</label>
                        <input
                            id="cert-approved-at"
                            type="date"
                            name="approved_at"
                            value="{{ old('approved_at', $certificateStudio['approved_at'] ?? now()->toDateString()) }}"
                            required
                            class="reo-input reo-tabular"
                        >
                    </div>

                    <div>
                        <label for="cert-expires-at" class="reo-label">Validity Expiration Date</label>
                        <input
                            id="cert-expires-at"
                            type="date"
                            name="expires_at"
                            value="{{ old('expires_at', $certificateStudio['expires_at'] ?? now()->addYear()->toDateString()) }}"
                            required
                            class="reo-input reo-tabular"
                        >
                    </div>

                    <div>
                        <label for="cert-pickup-date" class="reo-label">Hardcopy Pickup Schedule (Optional)</label>
                        <input
                            id="cert-pickup-date"
                            type="date"
                            name="pickup_date"
                            value="{{ old('pickup_date') }}"
                            min="{{ now()->toDateString() }}"
                            class="reo-input reo-tabular"
                        >
                    </div>

                    <div>
                        <label for="cert-signatory-name" class="reo-label">Signatory Name</label>
                        <input
                            id="cert-signatory-name"
                            type="text"
                            name="signatory_name"
                            value="{{ old('signatory_name', $certificateStudio['signatory_name'] ?? '') }}"
                            required
                            class="reo-input"
                        >
                    </div>

                    <div class="md:col-span-2">
                        <label for="cert-signatory-title" class="reo-label">Signatory Title / Designation</label>
                        <input
                            id="cert-signatory-title"
                            type="text"
                            name="signatory_title"
                            value="{{ old('signatory_title', $certificateStudio['signatory_title'] ?? '') }}"
                            required
                            class="reo-input"
                        >
                    </div>

                    <div class="md:col-span-2 lg:col-span-3">
                        <label for="cert-summary" class="reo-label">Cover Letter Special Conditions / Summary (Optional)</label>
                        <textarea
                            id="cert-summary"
                            name="summary"
                            rows="3"
                            placeholder="Optional post-approval monitoring instructions, annual progress report reminder, or exemption remarks..."
                            class="reo-textarea"
                        >{{ old('summary') }}</textarea>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-3 border-t border-hairline-subtle">
                    <p class="text-xs text-ink-muted">
                        Generates both the Cover Letter and <strong class="text-ink" x-text="activeTitle"></strong>, saves private PDF artifacts, and notifies the researcher.
                    </p>
                    <button type="submit" class="reo-btn reo-btn-success shrink-0">
                        Generate &amp; Seal Clearance Package
                    </button>
                </div>
            </form>
        @endif
    </div>
</section>
