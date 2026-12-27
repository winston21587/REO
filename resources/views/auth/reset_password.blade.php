@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
@endphp

<x-layouts.guest title="Choose New Password | WMSU REO Portal">
    <main class="reo-page-enter reo-safe-top reo-safe-bottom flex-1 flex flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md space-y-6">
            <a href="{{ route('home') }}" class="flex items-center justify-center gap-3">
                <img src="{{ $logoPath }}" alt="WMSU Research Ethics Office Seal" width="36" height="36" class="w-9 h-9 object-contain">
                <div>
                    <div class="font-heading text-base font-extrabold text-ink">WMSU REO Portal</div>
                    <div class="text-xs text-ink-muted">Password Reset</div>
                </div>
            </a>

            <div class="reo-card p-6 sm:p-8 space-y-6">
                <div>
                    <h1 class="font-heading text-2xl font-bold text-ink">Set a new password</h1>
                    <p class="mt-1.5 text-sm text-ink-secondary leading-relaxed">
                        Choose a strong password of at least 8 characters to regain access to your account.
                    </p>
                </div>

                <form
                    method="POST"
                    action="{{ route('password.update') }}"
                    x-data="{ submitting: false }"
                    @submit="submitting = true"
                    class="space-y-4"
                >
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">

                    <div>
                        <label for="email" class="reo-label">Email Address</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email', $email ?? '') }}"
                            required
                            autocomplete="email"
                            @class(['reo-input', 'reo-input-error' => $errors->has('email')])
                            @error('email') aria-invalid="true" @enderror
                        >
                        @error('email')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password" class="reo-label">New Password</label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            required
                            minlength="8"
                            autofocus
                            autocomplete="new-password"
                            placeholder="Minimum 8 characters"
                            @class(['reo-input', 'reo-input-error' => $errors->has('password')])
                            @error('password') aria-invalid="true" @enderror
                        >
                        @error('password')
                            <p class="reo-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="password_confirmation" class="reo-label">Confirm New Password</label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Re-enter new password"
                            class="reo-input"
                        >
                    </div>

                    <button type="submit" :disabled="submitting" class="reo-btn reo-btn-primary w-full">
                        <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                        <span x-text="submitting ? 'Updating password...' : 'Update Password'">Update Password</span>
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
