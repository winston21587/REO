<?php

use App\Enums\UserRole;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\RateLimitSubmissions;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'password.changed' => EnsurePasswordChanged::class,
            'rate_limit_submissions' => RateLimitSubmissions::class,
        ]);

        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => Route::has('login') ? route('login') : '/login');

        $middleware->redirectUsersTo(function (Request $request) {
            $user = Auth::user();
            if (! $user) {
                return '/';
            }

            if ($user->require_password_change && Route::has('password.change')) {
                return route('password.change');
            }

            $role = $user->role instanceof UserRole ? $user->role : UserRole::tryFrom((string) $user->role);

            $candidates = match ($role) {
                UserRole::Researcher => ['researcher.dashboard'],
                UserRole::Reviewer => ['reviewer.dashboard'],
                UserRole::Admin => ['secretariat.intake', 'secretariat.intake.index'],
                UserRole::Chair => ['chair.desk', 'chair.desk.index'],
                UserRole::SuperAdmin => ['super_admin.accounts.index', 'super_admin.accounts'],
                default => [],
            };

            foreach ($candidates as $routeName) {
                if (Route::has($routeName)) {
                    return route($routeName);
                }
            }

            return '/';
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $sanitizeInput = static function (array $data, int $depth = 0) use (&$sanitizeInput): array {
            if ($depth >= 4) {
                return [];
            }

            $clean = [];
            $count = 0;

            foreach ($data as $key => $value) {
                if ($count >= 40) {
                    break;
                }

                $keyStr = (string) $key;
                if (preg_match('/password|passwd|token|secret|^_token$|csrf|otp|authorization|cookie|api_?key|private_?key|credit_?card|cvv/i', $keyStr)) {
                    continue;
                }

                if ($value instanceof UploadedFile) {
                    $clean[$keyStr] = '[uploaded_file]';
                    $count++;
                    continue;
                }

                if (is_array($value)) {
                    $clean[$keyStr] = $sanitizeInput($value, $depth + 1);
                    $count++;
                    continue;
                }

                if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                    $clean[$keyStr] = $value;
                    $count++;
                    continue;
                }

                if (is_scalar($value)) {
                    $clean[$keyStr] = mb_strcut((string) $value, 0, 500, 'UTF-8');
                    $count++;
                }
            }

            return $clean;
        };

        $exceptions->render(function (\Throwable $e, Request $request) use ($sanitizeInput) {
            if (
                $e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof HttpResponseException
            ) {
                return null;
            }

            $status = match (true) {
                $e instanceof TokenMismatchException => 419,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };

            if ($status === 419 && $request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session token expired. Refresh and retry.',
                    'csrf_expired' => true,
                ], 419);
            }

            if ($request->expectsJson()) {
                return null;
            }

            if (! in_array($status, [403, 404, 419, 500], true) && $status < 500) {
                return null;
            }

            $rootException = ($e instanceof HttpExceptionInterface && $e->getPrevious() instanceof \Throwable)
                ? $e->getPrevious()
                : $e;

            $token = (string) Str::uuid();
            $rawMessage = trim((string) $rootException->getMessage());
            if ($rawMessage === '') {
                $rawMessage = trim((string) $e->getMessage());
            }
            if ($rawMessage === '') {
                $rawMessage = SymfonyResponse::$statusTexts[$status] ?? 'Unexpected server error.';
            }

            $rawTrace = $rootException->getTraceAsString();
            $cappedTrace = $rawTrace !== '' ? mb_strcut($rawTrace, 0, 12288, 'UTF-8') : null;

            $sanitizedUrl = $request->url();
            $sanitizedQuery = $sanitizeInput($request->query());
            if (! empty($sanitizedQuery)) {
                $sanitizedUrl .= '?' . http_build_query($sanitizedQuery);
            }

            $snapshot = [
                'http_status' => $status,
                'url' => mb_strcut($sanitizedUrl, 0, 2000, 'UTF-8'),
                'method' => strtoupper($request->method()),
                'route_name' => $request->route()?->getName(),
                'exception_class' => get_class($rootException),
                'error_message' => mb_strcut($rawMessage, 0, 2000, 'UTF-8'),
                'stack_trace' => $cappedTrace,
                'sanitized_input' => $sanitizeInput($request->all()),
                'captured_at' => now()->toIso8601String(),
            ];

            try {
                Cache::put("reo.crash.{$token}", $snapshot, now()->addMinutes(20));
            } catch (\Throwable) {
                $token = null;
            }

            // Share ONLY safe non-sensitive summary fields with public error views (never stack traces or raw paths)
            View::share('crashToken', $token);
            View::share('crashSummary', [
                'http_status' => $status,
                'method' => strtoupper($request->method()),
                'captured_at' => now()->format('M d, Y g:i A'),
            ]);

            return null;
        });
    })->create();
