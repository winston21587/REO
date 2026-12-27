<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Mail\WorkflowStatusMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordController extends Controller
{
    private const RESET_REQUEST_MAX = 5;
    private const RESET_REQUEST_DECAY = 900; // 15 minutes

    public function showForgotForm(): View
    {
        return view('auth.forgot_password');
    }

    public function sendResetLink(ForgotPasswordRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $throttleKey = 'password-forgot:' . Str::transliterate($email) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::RESET_REQUEST_MAX)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'email' => "Too many password reset requests. Please wait {$minutes} minute(s) before trying again.",
                ]);
        }

        RateLimiter::hit($throttleKey, self::RESET_REQUEST_DECAY);

        $user = User::where('email', $email)->where('is_active', true)->first();

        if ($user) {
            $plainToken = Str::random(64);
            $expireMinutes = (int) config('auth.passwords.users.expire', 60);
            $table = (string) config('auth.passwords.users.table', 'password_reset_tokens');

            DB::table($table)->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ]
            );

            $resetUrl = route('password.reset', [
                'token' => $plainToken,
                'email' => $user->email,
            ]);

            try {
                Mail::to($user->email)->send(new WorkflowStatusMail(
                    recipient: $user,
                    subjectLine: '[WMSU REO] Password Reset Request',
                    heading: 'Reset Your Portal Password',
                    bodyText: "We received a request to reset your WMSU REO Portal password. Use the button below to choose a new password. This link expires in {$expireMinutes} minutes.\n\nIf you did not request a password reset, no action is required.",
                    protocol: null,
                    actionUrl: $resetUrl,
                    actionLabel: 'Reset Password',
                ));
            } catch (\Throwable $e) {
                Log::warning('Password reset email delivery failed', [
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'error' => $e->getMessage(),
                ]);

                return back()
                    ->withInput(['email' => $email])
                    ->with('error', 'Unable to send the password reset email right now. Please try again later or contact the REO Secretariat.');
            }
        }

        // Generic response prevents email enumeration
        return back()->with('status', 'If an active account exists for that email address, a password reset link has been sent.');
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('auth.reset_password', [
            'token' => $token,
            'email' => strtolower(trim((string) $request->query('email', ''))),
        ]);
    }

    public function reset(ResetPasswordRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $token = (string) $request->validated('token');
        $password = (string) $request->validated('password');

        $table = (string) config('auth.passwords.users.table', 'password_reset_tokens');
        $expireMinutes = (int) config('auth.passwords.users.expire', 60);

        $record = DB::table($table)->where('email', $email)->first();

        $isTokenValid = $record !== null
            && $record->created_at !== null
            && ! Carbon::parse($record->created_at)->addMinutes($expireMinutes)->isPast()
            && Hash::check($token, (string) $record->token);

        if (! $isTokenValid) {
            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'email' => 'This password reset link is invalid or has expired. Please request a new one.',
                ]);
        }

        $user = User::where('email', $email)->where('is_active', true)->first();

        if (! $user) {
            DB::table($table)->where('email', $email)->delete();

            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'email' => 'This password reset link is invalid or has expired.',
                ]);
        }

        DB::transaction(function () use ($user, $password, $table, $email): void {
            $user->forceFill([
                'password' => $password,
                'require_password_change' => false,
                'remember_token' => Str::random(60),
            ])->save();

            DB::table($table)->where('email', $email)->delete();
        });

        return redirect()
            ->route('login')
            ->with('success', 'Your password has been reset successfully. You may now sign in.');
    }

    public function showChangeForm(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('auth.change_password', [
            'mustChange' => (bool) $user->require_password_change,
        ]);
    }

    public function storeChangePassword(ChangePasswordRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'require_password_change' => false,
            'remember_token' => Str::random(60),
        ])->save();

        // Regenerate session identifier after privilege/credential change
        $request->session()->regenerate();

        return redirect()
            ->to(LoginController::resolveDashboardUrl($user))
            ->with('success', 'Your password has been updated successfully.');
    }
}
