@php
    $logoPath = ($cms['website_logo'] ?? null) ? asset($cms['website_logo']) : asset('images/reoc-nobg.png');
    $authImage = ($cms['login_image'] ?? null) ? asset($cms['login_image']) : asset('images/wmsu1.jpg');
@endphp

<x-layouts.guest title="Sign In | WMSU REO Portal">
    <div class="flex-1 grid grid-cols-1 lg:grid-cols-12 min-h-dvh">
        {{-- Left Institutional Anchor Panel --}}
        <aside class="hidden lg:flex lg:col-span-5 relative bg-obsidian text-white flex-col justify-between p-10 overflow-hidden border-r border-obsidian-border">
            <img
                src="{{ $authImage }}"
                alt="Western Mindanao State University campus"
                width="900"
                height="1200"
                class="absolute inset-0 w-full h-full object-cover opacity-20 block"
            >
            <div class="absolute inset-0 bg-obsidian/80" aria-hidden="true"></div>

            <div class="relative z-10 flex items-center gap-3">
                <img
                    src="{{ $logoPath }}"
                    alt="WMSU Research Ethics Office Seal"
                    width="40"
                    height="40"
                    class="w-10 h-10 object-contain rounded-lg bg-white p-1 shrink-0"
                >
                <div>
                    <div class="font-heading text-base font-extrabold tracking-tight text-white">WMSU REO</div>
                    <div class="text-xs text-obsidian-muted">Research Ethics Office</div>
                </div>
            </div>

            <div class="relative z-10 space-y-4 max-w-md">
                <h2 class="font-heading text-2xl font-bold leading-snug text-white">
                    Research Ethics Review &amp; Clearance Portal
                </h2>
                <p class="text-sm text-obsidian-muted leading-relaxed">
                    Sign in to submit research proposals, respond to REO Secretariat screening, evaluate assigned protocols under SOP 4.3, or issue ethics clearance certificates.
                </p>
            </div>

            <div class="relative z-10 text-xs text-obsidian-subtle flex items-center justify-between gap-4 border-t border-obsidian-border pt-4">
                <span>Western Mindanao State University</span>
                <a href="{{ route('home') }}" class="text-white font-semibold hover:underline">Office Home</a>
            </div>
        </aside>

        {{-- Right Sign-In Stage --}}
        <main class="reo-page-enter reo-safe-top reo-safe-bottom lg:col-span-7 flex flex-col justify-center items-center px-4 sm:px-8 py-10">
            <div class="w-full max-w-md space-y-6">
                <div class="flex items-center justify-between lg:hidden">
                    <a href="{{ route('home') }}" class="flex items-center gap-2.5 min-w-0">
                        <img src="{{ $logoPath }}" alt="WMSU Research Ethics Office Seal" width="32" height="32" class="w-8 h-8 object-contain shrink-0">
                        <div class="min-w-0">
                            <span class="font-heading text-sm font-extrabold text-ink block leading-tight">WMSU REO</span>
                            <span class="text-[11px] text-ink-muted block leading-tight">Research Ethics Office</span>
                        </div>
                    </a>
                    <a href="{{ route('home') }}" class="reo-btn reo-btn-ghost reo-btn-sm text-crimson">Home</a>
                </div>

                <div class="reo-card p-6 sm:p-8 space-y-6">
                    <div>
                        <h1 class="font-heading text-2xl font-bold text-ink">Sign in to your account</h1>
                        <p class="mt-1 text-sm text-ink-muted">
                            Enter your institutional or registered email address and password.
                        </p>
                    </div>

                    @if (session('status'))
                        <div class="reo-callout reo-callout-emerald text-sm text-status-approved font-medium">
                            {{ session('status') }}
                        </div>
                    @endif

                    <form
                        method="POST"
                        action="{{ route('login.store') }}"
                        x-data="{ showPassword: false, submitting: false }"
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

                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label for="password" class="reo-label !mb-0">Password</label>
                                <a href="{{ route('password.request') }}" class="text-xs font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150">
                                    Forgot password?
                                </a>
                            </div>

                            <div class="relative">
                                <input
                                    id="password"
                                    name="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    @class(['reo-input pr-12', 'reo-input-error' => $errors->has('password')])
                                    @error('password') aria-invalid="true" @enderror
                                >
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute inset-y-0 right-0 min-w-[44px] flex items-center justify-center text-ink-muted hover:text-ink transition-colors duration-150"
                                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                >
                                    <svg x-show="!showPassword" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    </svg>
                                    <svg x-show="showPassword" x-cloak class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                                    </svg>
                                </button>
                            </div>
                            @error('password')
                                <p class="reo-error-text">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="flex items-center gap-2.5 pt-1">
                            <input
                                id="remember"
                                name="remember"
                                type="checkbox"
                                value="1"
                                @checked(old('remember'))
                                class="w-4 h-4 rounded border-hairline-strong accent-crimson"
                            >
                            <label for="remember" class="text-sm text-ink-secondary">Keep me signed in on this device</label>
                        </div>

                        <button
                            type="submit"
                            :disabled="submitting"
                            class="reo-btn reo-btn-primary w-full mt-2"
                        >
                            <span x-show="submitting" x-cloak class="reo-spinner" aria-hidden="true"></span>
                            <span x-text="submitting ? 'Signing in...' : 'Sign In'">Sign In</span>
                        </button>
                    </form>

                    <div class="pt-4 border-t border-hairline-subtle text-center text-sm text-ink-secondary">
                        New researcher?
                        <a href="{{ route('register') }}" class="font-semibold text-crimson hover:text-crimson-hover transition-colors duration-150">
                            Create an account
                        </a>
                    </div>
                </div>

                <p class="text-center text-xs text-ink-muted">
                    REO officers and ethics reviewers sign in with accounts provisioned by the Super Administrator.
                </p>
            </div>
        </main>
    </div>
</x-layouts.guest>
