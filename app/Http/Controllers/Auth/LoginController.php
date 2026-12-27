<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 900; // 15 minutes

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $throttleKey = $this->throttleKey($email, (string) $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            $minutes = (int) ceil($seconds / 60);

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => "Too many failed sign-in attempts. Please wait {$minutes} minute(s) before trying again.",
                ]);
        }

        $credentials = [
            'email' => $email,
            'password' => (string) $request->validated('password'),
        ];
        $remember = $request->boolean('remember');

        if (! Auth::attempt($credentials, $remember)) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors([
                    'email' => 'The provided credentials do not match our records.',
                ]);
        }

        /** @var User $user */
        $user = Auth::user();

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'Your account has been deactivated. Please contact the REO Secretariat.',
                ]);
        }

        if ($user->email_verified_at === null) {
            $pendingEmail = $user->email;
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put('otp_pending_email', $pendingEmail);

            return redirect()
                ->route('otp.show', ['email' => $pendingEmail])
                ->with('warning', 'Please verify your email address using the 6-digit verification code sent to your inbox.');
        }

        RateLimiter::clear($throttleKey);

        // Mitigate session fixation immediately upon authentication before ANY redirect
        $request->session()->regenerate();

        if ($user->require_password_change) {
            return redirect()
                ->route('password.change')
                ->with('warning', 'For your security, please update your temporary password before continuing.');
        }

        return redirect()->intended(self::resolveDashboardUrl($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with('info', 'You have been signed out safely.');
    }

    public function redirectDashboard(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return redirect()->to(self::resolveDashboardUrl($user));
    }

    public static function resolveDashboardUrl(User $user): string
    {
        $role = $user->role instanceof UserRole
            ? $user->role
            : UserRole::tryFrom((string) $user->role);

        $candidates = match ($role) {
            UserRole::Researcher => ['researcher.dashboard'],
            UserRole::Reviewer => ['reviewer.dashboard'],
            UserRole::Admin => ['secretariat.intake', 'secretariat.intake.index'],
            UserRole::Chair => ['chair.desk', 'chair.desk.index'],
            UserRole::SuperAdmin => ['super_admin.accounts', 'super_admin.accounts.index'],
            default => ['home'],
        };

        foreach ($candidates as $routeName) {
            if (Route::has($routeName)) {
                return route($routeName);
            }
        }

        return match ($role) {
            UserRole::Researcher => '/researcher/dashboard',
            UserRole::Reviewer => '/reviewer/dashboard',
            UserRole::Admin => '/secretariat/intake',
            UserRole::Chair => '/chair/desk',
            UserRole::SuperAdmin => '/super-admin/accounts',
            default => '/',
        };
    }

    private function throttleKey(string $email, string $ip): string
    {
        return 'login:' . Str::transliterate(strtolower($email)) . '|' . $ip;
    }
}
