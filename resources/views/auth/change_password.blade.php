@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
    $isMandatory = (bool) ($mustChange ?? false);
    $user = auth()->user();
@endphp

<x-layouts.guest title="Update Password | WMSU REO Portal">
    <main class="reo-page-enter reo-safe-top reo-safe-bottom flex-1 flex flex-col items-center justify-center px-4 py-10">
        <div class="w-full max-w-md space-y-6">
            <a href="{{ route('home') }}" class="flex items-center justify-center gap-3">
                <img src="{{ $logoPath }}" alt="WMSU Research Ethics Office Seal" width="36" height="36" class="w-9 h-9 object-contain">
                <div>
                    <div class="font-heading text-base font-extrabold text-ink">WMSU REO Portal</div>
                    <div class="text-xs text-ink-muted">Account Security</div>
                </div>
            </a>

            <div class="reo-card p-6 sm:p-8 space-y-6">
                <div>
                    <h1 class="font-heading text-2xl font-bold text-ink">Update your password</h1>
                    @if ($user)
                        <p class="mt-1 text-xs text-ink-muted">
                            Signed in as <strong class="font-semibold text-ink">{{ $user->email }}</strong>
                        </p>
                    @endif
                </div>

                @if ($isMandatory)
                    <div class="reo-callout reo-callout-amber space-y-1">
                        <p class="text-xs font-bold uppercase tracking-wider text-status-triage">
                            Mandatory Security Action Required
                        </p>
                        <p class="text-xs text-ink-secondary leading-relaxed">
                            Your account currently uses a temporary password issued by an administrator. Set a personal password of at least 8 characters before accessing your portal workspace.
                        </p>
                    </div>
                @endif

                <form
                    method="POST"
                    action="{{ route('password.change.store') }}"
                    x-data="{ submitting: false }"
                    @submit="submitting = true"
                    class="space-y-4"
                >
                    @csrf

                    @if (! $isMandatory)
                        <div>
                            <label for="current_password" class="reo-label">Current Password *</label>
                            <input
                                id="current_password"
                                name="current_password"
                                type="password"
                                required
                                autocomplete="current-password"
                                @class(['reo-input', 'reo-input-error' => $errors->has('current_password')])
                                @error('current_password') aria-invalid="true" @enderror
                            >
                            @error('current_password')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div>
                        <label for="password" class="reo-label">New Password *</label>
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
                        <label for="password_confirmation" class="reo-label">Confirm New Password *</label>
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
                        <span x-text="submitting ? 'Saving password...' : 'Save New Password'">Save New Password</span>
                    </button>
                </form>

                <div class="pt-4 border-t border-hairline-subtle flex items-center justify-between gap-3">
                    @if (! $isMandatory)
                        <a href="{{ route('dashboard') }}" class="text-xs font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150">
                            Return to Dashboard
                        </a>
                    @else
                        <span class="text-xs text-ink-muted">Session protected</span>
                    @endif

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="min-h-[36px] px-2 -mr-2 text-xs font-semibold text-ink-secondary hover:text-crimson transition-colors duration-150">
                            Sign Out
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </main>
</x-layouts.guest>
