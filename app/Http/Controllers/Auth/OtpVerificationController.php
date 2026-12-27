<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendOtpRequest;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Mail\OtpVerificationMail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OtpVerificationController extends Controller
{
    private const VERIFY_MAX_ATTEMPTS = 5;
    private const VERIFY_DECAY_SECONDS = 900; // 15 minutes
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const RESEND_WINDOW_MAX = 5;
    private const RESEND_WINDOW_SECONDS = 900;

    public function show(Request $request): View
    {
        $email = strtolower(trim((string) (
            $request->query('email') ?: $request->session()->get('otp_pending_email', '')
        )));

        if ($email !== '') {
            $request->session()->put('otp_pending_email', $email);
        }

        return view('auth.verify_otp', [
            'email' => $email,
            'ttlMinutes' => (int) config('reo.auth.otp_ttl_minutes', 10),
        ]);
    }

    public function verify(VerifyOtpRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $otp = (string) $request->validated('otp');
        $throttleKey = 'otp-verify:' . Str::transliterate($email) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::VERIFY_MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($throttleKey) / 60);

            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'otp' => "Too many failed verification attempts. Please wait {$minutes} minute(s) and try again.",
                ]);
        }

        $user = User::where('email', $email)->first();

        if ($user && $user->email_verified_at !== null) {
            $request->session()->forget('otp_pending_email');

            return redirect()
                ->route('login')
                ->with('info', 'Your email address is already verified. Please sign in.');
        }

        $isValid = $user !== null
            && $user->is_active
            && $user->otp_code_hash !== null
            && $user->otp_expires_at !== null
            && ! now()->greaterThan($user->otp_expires_at)
            && Hash::check($otp, $user->otp_code_hash);

        if (! $isValid) {
            RateLimiter::hit($throttleKey, self::VERIFY_DECAY_SECONDS);

            return back()
                ->withInput(['email' => $email])
                ->withErrors([
                    'otp' => 'Invalid or expired verification code. Please check your inbox or request a new code.',
                ]);
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill([
            'email_verified_at' => now(),
            'otp_code_hash' => null,
            'otp_expires_at' => null,
        ])->save();

        $request->session()->forget('otp_pending_email');

        return redirect()
            ->route('login')
            ->with('success', 'Your email has been verified! You may now sign in to the WMSU REO Portal.');
    }

    public function resend(ResendOtpRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $identityKey = Str::transliterate($email) . '|' . $request->ip();
        $cooldownKey = 'otp-resend-cd:' . $identityKey;
        $windowKey = 'otp-resend-win:' . $identityKey;

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            return back()
                ->withInput(['email' => $email])
                ->with('warning', "Please wait {$seconds} second(s) before requesting another verification code.");
        }

        if (RateLimiter::tooManyAttempts($windowKey, self::RESEND_WINDOW_MAX)) {
            $minutes = (int) ceil(RateLimiter::availableIn($windowKey) / 60);

            return back()
                ->withInput(['email' => $email])
                ->with('error', "Resend limit reached. Please wait {$minutes} minute(s) before trying again.");
        }

        RateLimiter::hit($cooldownKey, self::RESEND_COOLDOWN_SECONDS);
        RateLimiter::hit($windowKey, self::RESEND_WINDOW_SECONDS);

        $user = User::where('email', $email)->first();

        if ($user && $user->email_verified_at !== null) {
            return redirect()
                ->route('login')
                ->with('info', 'Your account is already verified. Please sign in.');
        }

        if (! $user || ! $user->is_active) {
            // Avoid account enumeration
            return redirect()
                ->route('otp.show', ['email' => $email])
                ->with('success', 'If an unverified account matches that email, a fresh 6-digit verification code has been sent.');
        }

        $ttlMinutes = (int) config('reo.auth.otp_ttl_minutes', 10);
        $otp = (string) random_int(100000, 999999);

        $user->forceFill([
            'otp_code_hash' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes($ttlMinutes),
        ])->save();

        $request->session()->put('otp_pending_email', $user->email);

        try {
            Mail::to($user->email)->send(new OtpVerificationMail(
                user: $user,
                otpCode: $otp,
                purpose: 'verify_email',
                ttlMinutes: $ttlMinutes,
            ));

            return redirect()
                ->route('otp.show', ['email' => $user->email])
                ->with('success', "A fresh 6-digit verification code has been sent to {$user->email}.");
        } catch (\Throwable $e) {
            Log::warning('OTP resend email delivery failed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('otp.show', ['email' => $user->email])
                ->with('error', 'Unable to send the verification email at the moment. Please try again shortly or contact the REO Secretariat.');
        }
    }
}
