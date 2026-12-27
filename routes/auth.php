<?php

use App\Http\Controllers\Auth\AccountSettingsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\OtpVerificationController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Public\ErrorReportController;
use App\Http\Controllers\Public\HealthController;
use App\Http\Controllers\Public\LandingController;
use App\Http\Controllers\Public\LegalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public, Authentication, Account Settings & Notification Routes
|--------------------------------------------------------------------------
| Zero closures — fully route-cacheable (`php artisan route:cache`).
*/

// Public Landing, Health, Legal & Resource Downloads
Route::get('/', [LandingController::class, 'index'])->name('home');
Route::get('/health', [HealthController::class, 'check'])->name('health');
Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/resources/{resource}/download', [LandingController::class, 'downloadResource'])
    ->middleware('throttle:60,1,public_resource')
    ->name('public.resources.download');

// Crash / Error Reporting Endpoint (Accessible to BOTH guests and authenticated users)
Route::post('/error-reports', [ErrorReportController::class, 'store'])
    ->middleware('throttle:10,10,error_reports')
    ->name('error_reports.store');

// Guest Authentication Routes
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:15,1,auth_login')
        ->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:5,15,auth_register')
        ->name('register.store');

    Route::get('/verify-otp', [OtpVerificationController::class, 'show'])->name('otp.show');
    Route::post('/verify-otp', [OtpVerificationController::class, 'verify'])
        ->middleware('throttle:10,15,auth_otp_verify')
        ->name('otp.verify');
    Route::post('/verify-otp/resend', [OtpVerificationController::class, 'resend'])
        ->middleware('throttle:5,15,auth_otp_resend')
        ->name('otp.resend');

    Route::get('/forgot-password', [PasswordController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'sendResetLink'])
        ->middleware('throttle:5,15,auth_password_email')
        ->name('password.email');
    Route::get('/reset-password/{token}', [PasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'reset'])
        ->middleware('throttle:5,15,auth_password_reset')
        ->name('password.update');
});

// Authenticated Core Routes (Accessible even before mandatory password change)
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/change-password', [PasswordController::class, 'showChangeForm'])->name('password.change');
    Route::post('/change-password', [PasswordController::class, 'storeChangePassword'])
        ->middleware('throttle:10,15,auth_password_change')
        ->name('password.change.store');
});

// Authenticated Shared Portal Routes (All 5 Roles)
Route::middleware(['auth', 'password.changed'])->group(function (): void {
    Route::get('/dashboard', [LoginController::class, 'redirectDashboard'])->name('dashboard');

    Route::get('/account/settings', [AccountSettingsController::class, 'edit'])->name('account.settings');
    Route::patch('/account/settings', [AccountSettingsController::class, 'update'])
        ->middleware('throttle:30,1,account_settings')
        ->name('account.settings.update');
    Route::put('/account/password', [AccountSettingsController::class, 'updatePassword'])
        ->middleware('throttle:10,15,account_password')
        ->name('account.password.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])
        ->middleware('throttle:60,1,notif_read')
        ->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])
        ->middleware('throttle:30,1,notif_read_all')
        ->name('notifications.read_all');
});
