@php
    use App\Enums\UserRole;
    use Illuminate\Support\Facades\Route;

    $logoPath = asset('images/reoc-nobg.png');
    $user = null;
    try {
        $user = auth()->user();
    } catch (\Throwable) {
        $user = null;
    }

    $roleEnum = $user?->role instanceof UserRole
        ? $user->role
        : UserRole::tryFrom((string) ($user?->role ?? ''));
    $roleTitle = match ($roleEnum) {
        UserRole::SuperAdmin => 'Super Administrator',
        UserRole::Admin => 'REO Secretariat',
        UserRole::Chair => 'REO Chair',
        UserRole::Reviewer => 'Ethics Reviewer',
        UserRole::Researcher => 'Researcher',
        default => 'Authorized User',
    };
    $initials = $user
        ? strtoupper(mb_substr((string) ($user->first_name ?? 'U'), 0, 1) . mb_substr((string) ($user->last_name ?? ''), 0, 1))
        : 'RE';
    $homeUrl = Route::has('home') ? route('home') : url('/');
    $dashboardUrl = Route::has('dashboard') ? route('dashboard') : $homeUrl;
    $loginUrl = Route::has('login') ? route('login') : url('/login');
    $reportUrl = Route::has('error_reports.store') ? route('error_reports.store') : url('/error-reports');

    $safeCrashToken = is_string($crashToken ?? null) ? $crashToken : '';
    $safeRequestUrl = '';
    $safeMethod = 'GET';
    $safeCsrf = '';
    $flashReference = null;
    try {
        $safeRequestUrl = request()->url();
        $safeMethod = strtoupper(request()->method());
        $safeCsrf = (string) csrf_token();
        $flashReference = session('crash_reference_code');
    } catch (\Throwable) {
        $safeRequestUrl = '';
    }
@endphp

<x-layouts.guest title="403 Access Restricted | WMSU REO Portal">
    <header class="sticky top-0 z-30 reo-safe-top bg-surface-card/95 backdrop-blur-md shadow-[0_1px_0_rgba(28,25,23,0.06)]">
        <div class="max-w-4xl mx-auto h-16 px-4 sm:px-6 flex items-center justify-between gap-4">
            <a href="{{ $homeUrl }}" class="flex items-center gap-2.5 min-w-0">
                <img
                    src="{{ $logoPath }}"
                    alt="WMSU Research Ethics Office Seal"
                    width="32"
                    height="32"
                    class="w-8 h-8 object-contain shrink-0"
                >
                <div class="min-w-0">
                    <div class="font-heading text-sm font-extrabold text-ink truncate leading-tight">WMSU REO</div>
                    <div class="text-[11px] font-medium text-ink-muted truncate leading-tight">Research Ethics Office</div>
                </div>
            </a>

            <a href="{{ $user ? $dashboardUrl : $homeUrl }}" class="reo-btn reo-btn-secondary reo-btn-sm shrink-0">
                {{ $user ? 'My Workspace' : 'Office Home' }}
            </a>
        </div>
    </header>

    <main class="reo-page-enter reo-safe-bottom flex-1 flex items-center justify-center px-4 py-10 sm:py-16">
        <div class="w-full max-w-lg reo-card p-6 sm:p-8 space-y-6">
            <div class="space-y-2">
                <div class="font-mono text-xs font-semibold text-crimson reo-tabular">HTTP 403</div>
                <h1 class="font-heading text-2xl sm:text-3xl font-extrabold text-ink tracking-tight">
                    Access Restricted
                </h1>
                <p class="text-sm text-ink-secondary leading-relaxed">
                    This portal section is reserved for authorized institutional roles under WMSU REO Standard Operating Procedures.
                </p>
            </div>

            @if ($user)
                <div class="reo-panel-muted space-y-3">
                    <div class="flex items-center justify-between gap-3 flex-wrap">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-9 h-9 rounded-lg bg-crimson text-white font-bold text-xs flex items-center justify-center shrink-0">
                                {{ $initials }}
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-ink truncate">
                                    {{ $user->first_name }} {{ $user->last_name }}
                                </p>
                                <p class="text-xs text-ink-muted truncate font-mono">
                                    {{ $user->email }}
                                </p>
                            </div>
                        </div>
                        <span class="reo-status reo-status-neutral">{{ $roleTitle }}</span>
                    </div>

                    <p class="text-xs text-ink-secondary leading-relaxed pt-2 border-t border-hairline-subtle">
                        You are signed in as <strong class="font-semibold text-ink">{{ $roleTitle }}</strong>. Return to your role workspace or sign in with an authorized account.
                    </p>
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                    <a href="{{ $dashboardUrl }}" class="reo-btn reo-btn-primary w-full sm:w-auto">
                        Return to My Dashboard
                    </a>

                    @if (Route::has('logout'))
                        <form method="POST" action="{{ route('logout') }}" class="w-full sm:w-auto">
                            @csrf
                            <button type="submit" class="reo-btn reo-btn-secondary w-full sm:w-auto">
                                Sign Out
                            </button>
                        </form>
                    @endif
                </div>
            @else
                <div class="reo-panel-muted text-sm text-ink-secondary leading-relaxed">
                    You are not currently signed in. Sign in with an authorized institutional account to access this section.
                </div>

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                    <a href="{{ $loginUrl }}" class="reo-btn reo-btn-primary w-full sm:w-auto">
                        Sign In to Portal
                    </a>
                    <a href="{{ $homeUrl }}" class="reo-btn reo-btn-secondary w-full sm:w-auto">
                        REO Public Home
                    </a>
                </div>
            @endif

            {{-- Collapsible Report This Error to Super Admin --}}
            <section
                x-data="{
                    open: {{ $flashReference ? 'true' : 'false' }},
                    submitting: false,
                    submitted: {{ $flashReference ? 'true' : 'false' }},
                    referenceCode: @js($flashReference ?? ''),
                    copied: false,
                    errorMsg: '',
                    userNotes: '',
                    async submitReport() {
                        if (this.submitting || this.submitted) return;
                        this.submitting = true;
                        this.errorMsg = '';
                        try {
                            const res = await fetch(@js($reportUrl), {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': @js($safeCsrf),
                                    'X-Requested-With': 'XMLHttpRequest'
                                },
                                body: JSON.stringify({
                                    crash_token: @js($safeCrashToken),
                                    http_status: 403,
                                    url: @js($safeRequestUrl) || window.location.href,
                                    method: @js($safeMethod),
                                    source: 'error_page',
                                    user_notes: this.userNotes,
                                    client_context: {
                                        viewport: window.innerWidth + 'x' + window.innerHeight,
                                        referrer: document.referrer || null,
                                        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || null
                                    }
                                })
                            });
                            const data = await res.json().catch(() => ({}));
                            if (!res.ok) {
                                this.errorMsg = data.message || 'Unable to send error report right now. Please try again.';
                                return;
                            }
                            this.referenceCode = data.reference_code || '';
                            this.submitted = true;
                        } catch (e) {
                            this.errorMsg = 'Network error while sending the report. Please try again.';
                        } finally {
                            this.submitting = false;
                        }
                    },
                    copyCode() {
                        if (!this.referenceCode || !navigator.clipboard) return;
                        navigator.clipboard.writeText(this.referenceCode).then(() => {
                            this.copied = true;
                            setTimeout(() => { this.copied = false; }, 2000);
                        }).catch(() => {});
                    }
                }"
                class="pt-5 border-t border-hairline-subtle space-y-3"
                aria-label="Report error to Super Admin"
            >
                <button
                    type="button"
                    @click="open = !open"
                    :aria-expanded="open.toString()"
                    class="w-full flex items-center justify-between gap-3 text-left min-h-[44px] px-3.5 py-2.5 rounded-lg bg-surface-muted hover:bg-surface-subtle transition-colors duration-150"
                >
                    <div class="min-w-0">
                        <span class="block text-sm font-bold text-ink">Report This Error to Super Admin</span>
                        <span class="block text-xs text-ink-muted mt-0.5">
                            Believe you should have access? Send an access report for review
                        </span>
                    </div>
                    <svg
                        class="w-4 h-4 text-ink-muted shrink-0 transition-transform duration-150"
                        :class="open ? 'rotate-180' : ''"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.75"
                        aria-hidden="true"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                    </svg>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    x-transition:enter="transition ease-out duration-150"
                    x-transition:enter-start="opacity-0 -translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-120"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 -translate-y-1"
                    class="space-y-3"
                >
                    <template x-if="submitted">
                        <div class="reo-callout reo-callout-emerald space-y-2.5" role="status">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="reo-status reo-status-approved">Report Logged</span>
                                <span class="reo-code" x-text="referenceCode"></span>
                            </div>
                            <p class="text-xs text-ink-secondary leading-relaxed">
                                Error report <strong class="font-semibold text-ink" x-text="referenceCode"></strong> has been sent to the Super Administrator.
                            </p>
                            <button type="button" @click="copyCode()" class="reo-btn reo-btn-secondary reo-btn-sm">
                                <span x-text="copied ? 'Copied Reference' : 'Copy Reference Code'"></span>
                            </button>
                        </div>
                    </template>

                    <template x-if="!submitted">
                        <form method="POST" action="{{ $reportUrl }}" @submit.prevent="submitReport()" class="reo-panel-muted space-y-3">
                            @csrf
                            <input type="hidden" name="crash_token" value="{{ $safeCrashToken }}">
                            <input type="hidden" name="http_status" value="403">
                            <input type="hidden" name="url" value="{{ $safeRequestUrl }}">
                            <input type="hidden" name="method" value="{{ $safeMethod }}">
                            <input type="hidden" name="source" value="error_page">

                            <div>
                                <label for="err403-notes" class="reo-label">What were you trying to do? (Optional)</label>
                                <textarea
                                    id="err403-notes"
                                    name="user_notes"
                                    x-model="userNotes"
                                    rows="3"
                                    maxlength="3000"
                                    placeholder="Describe the page or record you were trying to open..."
                                    class="reo-textarea min-h-[84px]"
                                ></textarea>
                            </div>

                            <p x-show="errorMsg" x-cloak class="reo-error-text mt-0" role="alert" x-text="errorMsg"></p>

                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <span class="text-xs text-ink-muted">Includes sanitized request metadata only.</span>
                                <button
                                    type="submit"
                                    :disabled="submitting"
                                    class="reo-btn reo-btn-primary reo-btn-sm w-full sm:w-auto"
                                >
                                    <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                                    <span x-text="submitting ? 'Sending Report...' : 'Submit Report'"></span>
                                </button>
                            </div>
                        </form>
                    </template>
                </div>
            </section>
        </div>
    </main>

    <footer class="border-t border-hairline/70 bg-surface-card/70 px-4 sm:px-8 py-3 text-xs text-ink-muted flex flex-col sm:flex-row items-center justify-between gap-1.5">
        <span>Western Mindanao State University Research Ethics Office (REO)</span>
        <span class="reo-tabular text-ink-subtle">PHREB-Accredited Ethics Board</span>
    </footer>
</x-layouts.guest>
