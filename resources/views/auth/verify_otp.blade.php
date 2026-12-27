@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
    $resolvedEmail = old('email', $email ?? '');
    $expiryMinutes = (int) ($ttlMinutes ?? 10);
@endphp

<x-layouts.guest title="Verify Email | WMSU REO Portal">
    <main class="reo-page-enter reo-safe-top reo-safe-bottom flex-1 flex flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md space-y-6">
            <a href="{{ route('home') }}" class="flex items-center justify-center gap-3">
                <img src="{{ $logoPath }}" alt="WMSU Research Ethics Office Seal" width="36" height="36" class="w-9 h-9 object-contain">
                <div>
                    <div class="font-heading text-base font-extrabold text-ink">WMSU REO Portal</div>
                    <div class="text-xs text-ink-muted">Email Verification</div>
                </div>
            </a>

            <div class="reo-card p-6 sm:p-8 space-y-6" x-data="{ email: @js($resolvedEmail), submitting: false, resending: false }">
                <div>
                    <h1 class="font-heading text-2xl font-bold text-ink">Enter 6-digit verification code</h1>
                    <p class="mt-1.5 text-sm text-ink-secondary leading-relaxed">
                        We sent a one-time 6-digit code to your registered email address. Codes expire after
                        <strong class="font-semibold text-ink reo-tabular">{{ $expiryMinutes }} minutes</strong>.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('otp.verify') }}"
                    @submit="submitting = true"
                    class="space-y-4"
                >
                    @csrf

                    <div>
                        <label for="otp_email" class="reo-label">Registered Email Address</label>
                        <input
                            id="otp_email"
                            name="email"
                            type="email"
                            x-model="email"
                            required
                            autocomplete="email"
                            placeholder="name@wmsu.edu.ph"
                            @class(['reo-input', 'reo-input-error' => $errors->has('email')])
                            @error('email') aria-invalid="true" @enderror
                        >
                        @error('email')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="otp_code" class="reo-label">6-Digit Verification Code</label>
                        <input
                            id="otp_code"
                            name="otp"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]{6}"
                            maxlength="6"
                            value="{{ old('otp') }}"
                            required
                            autofocus
                            autocomplete="one-time-code"
                            placeholder="000000"
                            @class([
                                'reo-input text-center font-mono text-xl font-bold tracking-[0.35em] reo-tabular',
                                'reo-input-error' => $errors->has('otp'),
                            ])
                            @error('otp') aria-invalid="true" @enderror
                        >
                        @error('otp')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                        <p class="reo-help-text">
                            Check your spam or junk folder if the email does not arrive within 2 minutes.
                        </p>
                    </div>

                    <button type="submit" :disabled="submitting" class="reo-btn reo-btn-primary w-full">
                        <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                        <span x-text="submitting ? 'Verifying...' : 'Verify Email Address'">Verify Email Address</span>
                    </button>
                </form>

                <div class="pt-4 border-t border-hairline-subtle flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <form
                        method="POST"
                        action="{{ route('otp.resend') }}"
                        @submit="resending = true"
                        class="w-full sm:w-auto"
                    >
                        @csrf
                        <input type="hidden" name="email" :value="email">
                        <button
                            type="submit"
                            :disabled="resending || !email"
                            class="reo-btn reo-btn-secondary reo-btn-sm w-full sm:w-auto"
                        >
                            <span x-show="resending" x-cloak class="reo-spinner" aria-hidden="true"></span>
                            <span x-text="resending ? 'Sending...' : 'Resend Code'">Resend Code</span>
                        </button>
                    </form>

                    <a href="{{ route('login') }}" class="text-center text-xs font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150">
                        Return to Sign In
                    </a>
                </div>
            </div>
        </div>
    </main>
</x-layouts.guest>
