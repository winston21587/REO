@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
@endphp

<x-layouts.guest title="Forgot Password | WMSU REO Portal">
    <main class="reo-page-enter reo-safe-top reo-safe-bottom flex-1 flex flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md space-y-6">
            <a href="{{ route('home') }}" class="flex items-center justify-center gap-3">
                <img src="{{ $logoPath }}" alt="WMSU Research Ethics Office Seal" width="36" height="36" class="w-9 h-9 object-contain">
                <div>
                    <div class="font-heading text-base font-extrabold text-ink">WMSU REO Portal</div>
                    <div class="text-xs text-ink-muted">Password Recovery</div>
                </div>
            </a>

            <div class="reo-card p-6 sm:p-8 space-y-6">
                <div>
                    <h1 class="font-heading text-2xl font-bold text-ink">Reset your password</h1>
                    <p class="mt-1.5 text-sm text-ink-secondary leading-relaxed">
                        Enter the email address associated with your account and we will send a secure password reset link.
                    </p>
                </div>

                @if (session('status'))
                    <div class="reo-callout reo-callout-emerald text-sm text-status-approved font-medium">
                        {{ session('status') }}
                    </div>
                @endif

                <form
                    method="POST"
                    action="{{ route('password.email') }}"
                    x-data="{ submitting: false }"
                    @submit="submitting = true"
                    class="space-y-4"
                >
                    @csrf

                    <div>
                        <label for="email" class="reo-label">Email Address</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            autocomplete="email"
                            placeholder="name@wmsu.edu.ph"
                            @class(['reo-input', 'reo-input-error' => $errors->has('email')])
                            @error('email') aria-invalid="true" @enderror
                        >
                        @error('email')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" :disabled="submitting" class="reo-btn reo-btn-primary w-full">
                        <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                        <span x-text="submitting ? 'Sending link...' : 'Send Reset Link'">Send Reset Link</span>
                    </button>
                </form>

                <div class="pt-4 border-t border-hairline-subtle text-center">
                    <a href="{{ route('login') }}" class="text-xs font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150">
                        Return to Sign In
                    </a>
                </div>
            </div>
        </div>
    </main>
</x-layouts.guest>
