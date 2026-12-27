@php
    use App\Models\CmsContent;

    $logoPath = CmsContent::resolveImageUrl($cms['website_logo'] ?? null, 'images/reoc-nobg.png');
    $officeAcronym = $cms['office_acronym'] ?? 'WMSU REO';
    $officeName = $cms['office_name'] ?? 'Research Ethics Office';
    $universityName = $cms['university_name'] ?? 'Western Mindanao State University';
    $footerAbout = $cms['footer_about'] ?? $cms['footer_description'] ?? 'Safeguarding the rights and welfare of human participants and animal subjects in research through ethical review and compliance at Western Mindanao State University.';
    $footerAddress = $cms['footer_address'] ?? "2nd Floor, Research Center Building (Campus A), Western Mindanao State University\nNormal Road, Baliwasan, Zamboanga City 7000, Philippines";
    $footerEmail = $cms['footer_email'] ?? 'reo@wmsu.edu.ph';
    $footerPhone = $cms['footer_phone'] ?? '0997 632 3622 / (062) 991-1771';
@endphp

<x-layouts.guest
    :title="'WMSU REO Mobile App — Coming Soon | ' . $officeAcronym"
    :description="'Official Android APK distribution page for the ' . $universityName . ' ' . $officeName . ' mobile application.'"
>
    {{-- Institutional Header Shell --}}
    <header class="sticky top-0 z-30 reo-safe-top bg-surface-card/95 backdrop-blur-md shadow-[0_1px_0_rgba(28,25,23,0.06)]">
        <div class="max-w-7xl mx-auto h-16 px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-3 min-w-0">
                <img
                    src="{{ $logoPath }}"
                    alt="{{ $universityName }} {{ $officeName }} Seal"
                    width="38"
                    height="38"
                    class="w-9 h-9 object-contain shrink-0"
                >
                <div class="min-w-0">
                    <div class="font-heading text-sm sm:text-base font-extrabold tracking-tight text-ink truncate">
                        {{ $officeAcronym }}
                    </div>
                    <div class="text-[11px] font-medium text-ink-muted truncate hidden sm:block">
                        {{ $officeName }}
                    </div>
                </div>
            </a>

            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('home') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
                    Return Home
                </a>
                @auth
                    <a href="{{ route('dashboard') }}" class="reo-btn reo-btn-primary reo-btn-sm">
                        Open Portal
                    </a>
                @else
                    <a href="{{ route('login') }}" class="reo-btn reo-btn-primary reo-btn-sm">
                        Sign In
                    </a>
                @endauth
            </div>
        </div>
    </header>

    <main class="reo-page-enter flex-1 max-w-4xl w-full mx-auto px-4 sm:px-6 py-12 sm:py-16">
        <div class="space-y-8">
            <div class="space-y-3 max-w-2xl">
                <h1 class="font-heading text-3xl sm:text-4xl font-extrabold text-ink tracking-[-0.025em] leading-tight">
                    WMSU REO Mobile App
                </h1>
                <p class="text-base text-ink-secondary leading-relaxed">
                    WMSU REO Mobile App &mdash; Coming Soon. Official Android installation packages for researchers, reviewers, and committee officers will be published on this page.
                </p>
            </div>

            {{-- Clean Empty Release Package Slot --}}
            <section class="reo-card overflow-hidden" aria-labelledby="apk-release-heading">
                <div class="px-6 py-5 sm:px-8 border-b border-hairline-subtle bg-surface-50 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="apk-release-heading" class="font-heading text-base font-bold text-ink">
                            Android Application Package (APK)
                        </h2>
                        <p class="mt-0.5 text-xs text-ink-muted">
                            Direct institutional release slot
                        </p>
                    </div>
                    <span class="reo-status reo-status-neutral">
                        Coming Soon
                    </span>
                </div>

                <div class="p-6 sm:p-8 space-y-6">
                    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-5 pb-6 border-b border-hairline-subtle">
                        <div class="space-y-1">
                            <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Platform</dt>
                            <dd class="text-sm font-semibold text-ink">Android (APK)</dd>
                        </div>
                        <div class="space-y-1">
                            <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Current Build</dt>
                            <dd class="font-mono text-sm font-medium text-ink-muted reo-tabular">Unpublished</dd>
                        </div>
                        <div class="space-y-1">
                            <dt class="text-xs font-bold uppercase tracking-wider text-ink-muted">Availability</dt>
                            <dd class="text-sm font-semibold text-ink">Pending Release</dd>
                        </div>
                    </dl>

                    {{-- Intentionally Empty Release Slot (Zero Fake Download Links) --}}
                    <div class="reo-panel-muted p-6 sm:p-8 text-center space-y-3">
                        <div class="mx-auto w-11 h-11 rounded-xl bg-surface-card text-ink-muted flex items-center justify-center shadow-[0_1px_2px_rgba(28,25,23,0.06)]" aria-hidden="true">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3" />
                            </svg>
                        </div>
                        <div class="space-y-1">
                            <h3 class="font-heading text-sm font-bold text-ink">
                                No APK package uploaded yet
                            </h3>
                            <p class="text-xs sm:text-sm text-ink-secondary max-w-[52ch] mx-auto leading-relaxed">
                                The signed WMSU REO Android APK package will appear in this release slot once published by the {{ $officeName }}.
                            </p>
                        </div>
                        <div class="pt-2">
                            <button
                                type="button"
                                disabled
                                aria-disabled="true"
                                class="reo-btn reo-btn-secondary opacity-60 cursor-not-allowed"
                            >
                                Android APK Coming Soon
                            </button>
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-2">
                        <p class="text-xs sm:text-sm text-ink-secondary max-w-[56ch] leading-relaxed">
                            In the meantime, the {{ $officeAcronym }} Web Portal is fully accessible from any mobile browser with offline draft support.
                        </p>
                        @auth
                            <a href="{{ route('dashboard') }}" class="reo-btn reo-btn-primary shrink-0 self-start sm:self-center">
                                Open Web Portal
                            </a>
                        @else
                            <a href="{{ route('login') }}" class="reo-btn reo-btn-primary shrink-0 self-start sm:self-center">
                                Open Web Portal
                            </a>
                        @endauth
                    </div>
                </div>
            </section>
        </div>
    </main>

    {{-- Institutional Footer Shell --}}
    <footer class="bg-obsidian text-obsidian-muted reo-safe-bottom mt-auto">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 grid grid-cols-1 md:grid-cols-12 gap-8">
            <div class="md:col-span-5 space-y-3">
                <div class="flex items-center gap-3">
                    <img
                        src="{{ $logoPath }}"
                        alt="{{ $universityName }} {{ $officeName }} Seal"
                        width="32"
                        height="32"
                        class="w-8 h-8 object-contain rounded-full bg-white/5 ring-1 ring-white/10 p-0.5 shrink-0"
                    >
                    <div>
                        <div class="font-heading text-sm font-bold text-white">{{ $universityName }}</div>
                        <div class="text-xs text-obsidian-muted">{{ $officeName }} ({{ $officeAcronym }})</div>
                    </div>
                </div>
                <p class="text-xs text-obsidian-muted max-w-[46ch] leading-relaxed">
                    {{ $footerAbout }}
                </p>
            </div>

            <div class="md:col-span-4 space-y-2 text-xs">
                <h2 class="font-heading text-xs font-bold uppercase tracking-wider text-white">Office Directory</h2>
                <p class="text-obsidian-muted leading-relaxed">{!! nl2br(e($footerAddress)) !!}</p>
                <p class="text-obsidian-muted">
                    Email: <a href="mailto:{{ $footerEmail }}" class="text-white hover:underline">{{ $footerEmail }}</a>
                </p>
                <p class="text-obsidian-muted reo-tabular">Contact: {{ $footerPhone }}</p>
            </div>

            <div class="md:col-span-3 space-y-2 text-xs">
                <h2 class="font-heading text-xs font-bold uppercase tracking-wider text-white">Navigation</h2>
                <ul class="space-y-1.5">
                    <li><a href="{{ route('home') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Home</a></li>
                    <li><a href="{{ route('home') }}#schedule" class="text-obsidian-muted hover:text-white transition-colors duration-150">Weekly Schedule</a></li>
                    <li><a href="{{ route('login') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Portal Sign In</a></li>
                    <li><a href="{{ route('legal.terms') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Terms of Service</a></li>
                    <li><a href="{{ route('legal.privacy') }}" class="text-obsidian-muted hover:text-white transition-colors duration-150">Privacy Policy</a></li>
                </ul>
            </div>
        </div>

        <div class="border-t border-obsidian-border py-4 px-4 sm:px-6 lg:px-8">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-xs text-obsidian-subtle">
                <span>&copy; {{ date('Y') }} {{ $universityName }} {{ $officeName }} ({{ $officeAcronym }}).</span>
                <span>Aligned with PHREB, NEGRIHP 2022 &amp; RA 10173</span>
            </div>
        </div>
    </footer>
</x-layouts.guest>
