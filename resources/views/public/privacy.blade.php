@php
    use App\Models\CmsContent;

    $logoPath = CmsContent::resolveImageUrl($cms['website_logo'] ?? null, 'images/reoc-nobg.png');
    $officeAcronym = $cms['office_acronym'] ?? 'WMSU REO';
    $officeName = $cms['office_name'] ?? 'Research Ethics Office';
    $universityName = $cms['university_name'] ?? 'Western Mindanao State University';
    $effectiveDate = $cms['privacy_effective_date'] ?? 'Effective January 2026 · Republic Act No. 10173 Compliant';
    $renderedPrivacy = filled($privacyHtml ?? null)
        ? $privacyHtml
        : CmsContent::sanitizeHtml($cms['privacy_content'] ?? '');
@endphp

<x-layouts.guest :title="'Privacy Policy | ' . $officeAcronym . ' Portal'">
    <header class="sticky top-0 z-30 reo-safe-top bg-surface-card/95 backdrop-blur-md shadow-[0_1px_0_rgba(28,25,23,0.06)]">
        <div class="max-w-4xl mx-auto h-16 px-4 sm:px-6 flex items-center justify-between gap-4">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 min-w-0">
                <img src="{{ $logoPath }}" alt="{{ $universityName }} {{ $officeName }} Seal" width="32" height="32" class="w-8 h-8 object-contain shrink-0">
                <span class="font-heading text-sm font-bold text-ink truncate">{{ $officeAcronym }} Portal</span>
            </a>

            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('home') }}" class="reo-btn reo-btn-secondary reo-btn-sm">Return Home</a>
                @guest
                    <a href="{{ route('login') }}" class="reo-btn reo-btn-primary reo-btn-sm">Sign In</a>
                @endguest
            </div>
        </div>
    </header>

    <main class="reo-page-enter flex-1 max-w-4xl w-full mx-auto px-4 sm:px-6 py-8 sm:py-10 reo-safe-bottom">
        <article class="reo-card overflow-hidden">
            <div class="px-6 py-6 sm:px-8 border-b border-hairline-subtle bg-surface-50 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                <div>
                    <h1 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink">Privacy Policy</h1>
                    <p class="mt-1 text-xs font-medium text-ink-muted">
                        {{ $universityName }} {{ $officeName }} ({{ $officeAcronym }})
                    </p>
                </div>
                @if (filled($effectiveDate))
                    <span class="font-mono text-xs font-medium text-ink-muted reo-tabular shrink-0">
                        {{ $effectiveDate }}
                    </span>
                @endif
            </div>

            <div class="p-6 sm:p-8 text-sm text-ink-secondary leading-relaxed max-w-[72ch]">
                @if (filled($renderedPrivacy))
                    <div class="[&_h2]:font-heading [&_h2]:text-base [&_h2]:font-bold [&_h2]:text-ink [&_h2]:mt-6 [&_h2]:mb-2 [&_h2]:pt-4 [&_h2]:border-t [&_h2]:border-hairline-subtle [&_h2:first-child]:mt-0 [&_h2:first-child]:pt-0 [&_h2:first-child]:border-t-0 [&_h3]:font-heading [&_h3]:text-sm [&_h3]:font-bold [&_h3]:text-ink [&_h3]:mt-4 [&_h3]:mb-1.5 [&_p]:mb-3 [&_p:last-child]:mb-0 [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:space-y-1.5 [&_ul]:mb-3 [&_ol]:list-decimal [&_ol]:pl-5 [&_ol]:space-y-1.5 [&_ol]:mb-3 [&_strong]:font-semibold [&_strong]:text-ink [&_a]:font-semibold [&_a]:text-crimson [&_a]:hover:underline [&_hr]:my-6 [&_hr]:border-hairline-subtle">
                        {!! $renderedPrivacy !!}
                    </div>
                @else
                    <p class="text-ink-muted">
                        Privacy Policy content has not been published yet. For privacy inquiries, contact the {{ $officeName }} Secretariat at
                        <a href="mailto:{{ $cms['footer_email'] ?? 'reo@wmsu.edu.ph' }}" class="font-semibold text-crimson hover:underline">{{ $cms['footer_email'] ?? 'reo@wmsu.edu.ph' }}</a>.
                    </p>
                @endif
            </div>

            <div class="reo-card-footer">
                <a href="{{ route('legal.terms') }}" class="text-xs font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150">
                    Read Terms of Service
                </a>
                <a href="{{ route('home') }}" class="reo-btn reo-btn-secondary reo-btn-sm">
                    Back to Home
                </a>
            </div>
        </article>
    </main>
</x-layouts.guest>
