<?php

namespace App\Http\Controllers\Public;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ErrorReport;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class ErrorReportController extends Controller
{
    /**
     * @var list<string>
     */
    private const ALLOWED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $rawClientContext = $request->input('client_context');
        if (is_string($rawClientContext) && trim($rawClientContext) !== '') {
            $decoded = json_decode($rawClientContext, true);
            $request->merge([
                'client_context' => is_array($decoded) ? $decoded : null,
            ]);
        } elseif ($rawClientContext === '') {
            $request->merge(['client_context' => null]);
        }

        $validated = $request->validate([
            'crash_token' => ['nullable', 'string', 'max:64', 'regex:/^[a-zA-Z0-9\-]+$/'],
            'http_status' => ['nullable', 'integer', 'min:100', 'max:599'],
            'url' => ['nullable', 'string', 'max:2000'],
            'method' => ['nullable', 'string', 'max:16'],
            'source' => ['nullable', 'string', 'max:64'],
            'error_message' => ['nullable', 'string', 'max:2000'],
            'user_notes' => ['nullable', 'string', 'max:3000'],
            'client_context' => ['nullable', 'array'],
        ]);

        // Hydrate server-side diagnostic snapshot if crash_token is valid (one-time consume)
        $snapshot = null;
        $crashToken = isset($validated['crash_token']) ? trim((string) $validated['crash_token']) : '';
        if ($crashToken !== '') {
            try {
                $cached = Cache::pull("reo.crash.{$crashToken}");
                if (is_array($cached)) {
                    $snapshot = $cached;
                }
            } catch (\Throwable) {
                $snapshot = null;
            }
        }

        $httpStatus = (int) ($snapshot['http_status'] ?? $validated['http_status'] ?? 500);
        if ($httpStatus < 100 || $httpStatus > 599) {
            $httpStatus = 500;
        }

        $rawUrl = (string) ($snapshot['url']
            ?? $validated['url']
            ?? $request->headers->get('referer')
            ?? $request->url());
        $cleanUrl = $this->sanitizeUrl($rawUrl, $request->url());

        $rawMethod = strtoupper(trim((string) ($snapshot['method'] ?? $validated['method'] ?? 'GET')));
        $cleanMethod = in_array($rawMethod, self::ALLOWED_METHODS, true) ? $rawMethod : 'GET';

        $routeName = isset($snapshot['route_name']) && is_string($snapshot['route_name'])
            ? mb_strcut(trim($snapshot['route_name']), 0, 255, 'UTF-8')
            : null;

        $exceptionClass = isset($snapshot['exception_class']) && is_string($snapshot['exception_class'])
            ? mb_strcut(trim($snapshot['exception_class']), 0, 255, 'UTF-8')
            : null;

        $rawMessage = trim((string) ($snapshot['error_message'] ?? $validated['error_message'] ?? ''));
        $errorMessage = $rawMessage !== ''
            ? mb_strcut($rawMessage, 0, 2000, 'UTF-8')
            : sprintf('User-submitted HTTP %d error report.', $httpStatus);

        $stackTrace = isset($snapshot['stack_trace']) && is_string($snapshot['stack_trace']) && trim($snapshot['stack_trace']) !== ''
            ? mb_strcut($snapshot['stack_trace'], 0, 12288, 'UTF-8')
            : null;

        $userNotes = isset($validated['user_notes']) && trim((string) $validated['user_notes']) !== ''
            ? mb_strcut(trim((string) $validated['user_notes']), 0, 3000, 'UTF-8')
            : null;

        $source = isset($validated['source']) && trim((string) $validated['source']) !== ''
            ? mb_strcut(trim((string) $validated['source']), 0, 64, 'UTF-8')
            : 'error_page';

        $sanitizedClientContext = is_array($validated['client_context'] ?? null)
            ? $this->sanitizeContext($validated['client_context'])
            : null;

        $contextPayload = array_filter([
            'source' => $source,
            'crash_token_hydrated' => $snapshot !== null,
            'captured_at' => $snapshot['captured_at'] ?? now()->toIso8601String(),
            'ip_address' => $request->ip(),
            'sanitized_input' => isset($snapshot['sanitized_input']) && is_array($snapshot['sanitized_input'])
                ? $snapshot['sanitized_input']
                : null,
            'client_context' => ! empty($sanitizedClientContext) ? $sanitizedClientContext : null,
        ], static fn ($value) => $value !== null);

        // Always resolve identity from server session, never from client input
        $user = $request->user();
        $userId = $user?->id;
        $userRole = $user
            ? ($user->role instanceof UserRole ? $user->role->value : strtolower((string) $user->role))
            : 'guest';

        $userAgent = mb_strcut((string) ($request->userAgent() ?? ''), 0, 1000, 'UTF-8') ?: null;

        $report = $this->createReportAndNotifySuperAdmins(
            userId: $userId,
            userRole: $userRole,
            httpStatus: $httpStatus,
            url: $cleanUrl,
            method: $cleanMethod,
            routeName: $routeName,
            exceptionClass: $exceptionClass,
            errorMessage: $errorMessage,
            stackTrace: $stackTrace,
            userNotes: $userNotes,
            userAgent: $userAgent,
            context: $contextPayload,
            reporter: $user,
        );

        $message = "Crash report {$report->reference_code} sent to Super Admin. Thank you!";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'reference_code' => $report->reference_code,
                'message' => $message,
            ], 201);
        }

        return redirect()
            ->back()
            ->with('success', $message)
            ->with('crash_reference_code', $report->reference_code);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function createReportAndNotifySuperAdmins(
        ?int $userId,
        string $userRole,
        int $httpStatus,
        string $url,
        string $method,
        ?string $routeName,
        ?string $exceptionClass,
        string $errorMessage,
        ?string $stackTrace,
        ?string $userNotes,
        ?string $userAgent,
        array $context,
        ?User $reporter,
    ): ErrorReport {
        $attempts = 0;

        while (true) {
            try {
                return DB::transaction(static function () use (
                    $userId,
                    $userRole,
                    $httpStatus,
                    $url,
                    $method,
                    $routeName,
                    $exceptionClass,
                    $errorMessage,
                    $stackTrace,
                    $userNotes,
                    $userAgent,
                    $context,
                    $reporter,
                ): ErrorReport {
                    $report = ErrorReport::create([
                        'reference_code' => ErrorReport::generateReferenceCode(),
                        'user_id' => $userId,
                        'user_role' => $userRole,
                        'status' => ErrorReport::STATUS_OPEN,
                        'http_status' => $httpStatus,
                        'url' => $url,
                        'method' => $method,
                        'route_name' => $routeName,
                        'exception_class' => $exceptionClass,
                        'error_message' => $errorMessage,
                        'stack_trace' => $stackTrace,
                        'user_notes' => $userNotes,
                        'user_agent' => $userAgent,
                        'context' => $context,
                    ]);

                    $actionUrl = Route::has('super_admin.error_reports.index')
                        ? route('super_admin.error_reports.index', ['report' => $report->id])
                        : '/super-admin/error-reports?report=' . $report->id;

                    $reporterLabel = $reporter
                        ? sprintf('%s (%s)', $reporter->full_name, $userRole)
                        : 'Guest visitor';

                    $summarySnippet = $userNotes
                        ? 'Note: ' . Str::limit($userNotes, 140)
                        : Str::limit($errorMessage, 140);

                    $title = Str::limit(
                        sprintf('Crash Report %s (HTTP %d)', $report->reference_code, $report->http_status),
                        250
                    );
                    $body = sprintf(
                        '%s reported an HTTP %d error on %s. %s',
                        $reporterLabel,
                        $report->http_status,
                        Str::limit($report->url, 100),
                        $summarySnippet
                    );

                    $superAdmins = User::query()
                        ->where('role', UserRole::SuperAdmin->value)
                        ->where('is_active', true)
                        ->get(['id']);

                    foreach ($superAdmins as $admin) {
                        UserNotification::create([
                            'user_id' => $admin->id,
                            'protocol_id' => null,
                            'title' => $title,
                            'message' => $body,
                            'type' => 'error',
                            'action_url' => $actionUrl,
                            'is_read' => false,
                        ]);
                    }

                    return $report;
                });
            } catch (QueryException $e) {
                $attempts++;
                if ($attempts >= 3) {
                    throw $e;
                }
            }
        }
    }

    private function sanitizeUrl(string $rawUrl, string $fallback): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', '', $rawUrl));
        if ($clean === '') {
            $clean = $fallback;
        }

        $parts = parse_url($clean);
        if (is_array($parts) && isset($parts['query']) && $parts['query'] !== '') {
            $queryParams = [];
            parse_str($parts['query'], $queryParams);
            $safeQuery = $this->sanitizeContext($queryParams);
            $base = (isset($parts['scheme']) ? $parts['scheme'] . '://' : '')
                . (isset($parts['host']) ? $parts['host'] : '')
                . (isset($parts['port']) ? ':' . $parts['port'] : '')
                . ($parts['path'] ?? '');
            $clean = $base . (! empty($safeQuery) ? '?' . http_build_query($safeQuery) : '');
        }

        return mb_strcut($clean, 0, 2000, 'UTF-8');
    }

    /**
     * Recursively sanitize client-supplied diagnostic context and drop sensitive keys.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitizeContext(array $data, int $depth = 0): array
    {
        if ($depth >= 3) {
            return [];
        }

        $clean = [];
        $count = 0;

        foreach ($data as $key => $value) {
            if ($count >= 30) {
                break;
            }

            $keyStr = mb_strcut((string) $key, 0, 80, 'UTF-8');
            if (preg_match('/password|passwd|token|secret|^_token$|csrf|otp|authorization|cookie|api_?key|private_?key|credit_?card|cvv/i', $keyStr)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$keyStr] = $this->sanitizeContext($value, $depth + 1);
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
    }
}
