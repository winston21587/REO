<?php

namespace App\Http\Middleware;

use App\Models\Protocol;
use App\Models\StagedUpload;
use App\Models\SubmissionAttempt;
use App\Services\SubmissionRateLimitService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class RateLimitSubmissions
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('post') || ! Auth::check()) {
            return $next($request);
        }

        $user = Auth::user();
        $researcher = $user->researcher;

        if (! $researcher) {
            return $this->deny($request, 'Only registered researchers may submit protocols.', 403);
        }

        // 0. Pass through idempotent retries for the same researcher without tripping cooldown/quota 429
        $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?: $request->input('idempotency_key', '')));
        if (
            $idempotencyKey !== ''
            && Protocol::where('researcher_id', $researcher->id)
                ->where('idempotency_key', $idempotencyKey)
                ->exists()
        ) {
            return $next($request);
        }

        $cooldownSeconds = (int) config('reo.rate_limits.cooldown_seconds', 5);
        $hourlyLimit = (int) config('reo.rate_limits.hourly_max', 10);
        $dailyLimit = (int) config('reo.rate_limits.daily_max', 30);
        $maxFileBytes = (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024);
        $maxTotalBytes = (int) config('reo.uploads.max_total_size_bytes', 150 * 1024 * 1024);
        $maxFiles = (int) config('reo.uploads.max_files_per_submission', 20);

        $cooldownKey = SubmissionRateLimitService::cooldownKey($researcher->id);
        $cooldownTimeKey = SubmissionRateLimitService::cooldownTimeKey($researcher->id);
        $hourlyKey = SubmissionRateLimitService::hourlyKey($researcher->id);
        $dailyKey = SubmissionRateLimitService::dailyKey($researcher->id);
        $timesKey = SubmissionRateLimitService::timesKey($researcher->id);

        // 1. Cooldown check
        if (Cache::has($cooldownKey)) {
            $this->logAttempt($researcher->id, 'blocked', 429, $request);

            return $this->deny(
                $request,
                "Please wait {$cooldownSeconds} seconds before submitting again.",
                429,
                ['retry_after' => $cooldownSeconds]
            );
        }

        // 2. Hourly throttle
        $hourlyCount = (int) Cache::get($hourlyKey, 0);
        if ($hourlyCount >= $hourlyLimit) {
            $this->logAttempt($researcher->id, 'blocked', 429, $request);

            return $this->deny(
                $request,
                "Hourly submission limit reached ({$hourlyLimit} per hour). Please try again later.",
                429,
                ['limit' => $hourlyLimit, 'current' => $hourlyCount, 'retry_after' => 3600]
            );
        }

        // 3. Daily throttle
        $dailyCount = (int) Cache::get($dailyKey, 0);
        if ($dailyCount >= $dailyLimit) {
            $this->logAttempt($researcher->id, 'blocked', 429, $request);

            return $this->deny(
                $request,
                "Daily submission limit reached ({$dailyLimit} per 24 hours). Please try again tomorrow.",
                429,
                ['limit' => $dailyLimit, 'current' => $dailyCount, 'retry_after' => 86400]
            );
        }

        // 4. Duplicate study title within 24 hours (only for new submissions without matching idempotency key)
        if ($this->isDuplicateSubmission($researcher->id, $request)) {
            $this->logAttempt($researcher->id, 'blocked', 409, $request);

            return $this->deny(
                $request,
                'A research protocol with this exact title was already submitted in the last 24 hours.',
                409
            );
        }

        // 5. File count, per-file size (25MB), and total size (150MB) across direct files + staged uploads
        [$fileCount, $totalBytes, $oversizedName] = $this->inspectPayloadFiles($request, $user->id, $maxFileBytes);

        if ($oversizedName !== null) {
            $maxMb = (int) config('reo.uploads.max_file_size_mb', 25);
            $this->logAttempt($researcher->id, 'blocked', 413, $request);

            return $this->deny(
                $request,
                "File \"{$oversizedName}\" exceeds the {$maxMb} MB per-file limit.",
                413,
                ['max_file_size_mb' => $maxMb]
            );
        }

        if ($fileCount > $maxFiles) {
            $this->logAttempt($researcher->id, 'blocked', 422, $request);

            return $this->deny(
                $request,
                "Too many files attached. Maximum {$maxFiles} files per submission.",
                422,
                ['file_limit' => $maxFiles, 'current_files' => $fileCount]
            );
        }

        if ($totalBytes > $maxTotalBytes) {
            $maxTotalMb = (int) config('reo.uploads.max_total_size_mb', 150);
            $currentMb = round($totalBytes / 1048576, 2);
            $this->logAttempt($researcher->id, 'blocked', 413, $request);

            return $this->deny(
                $request,
                "Total upload size ({$currentMb} MB) exceeds the {$maxTotalMb} MB submission limit.",
                413,
                ['size_limit_mb' => $maxTotalMb, 'current_size_mb' => $currentMb]
            );
        }

        // Reserve quota before execution
        $submissionTimes = array_values(array_filter(
            (array) Cache::get($timesKey, []),
            static fn ($ts) => (now()->timestamp - (int) $ts) < 86400
        ));
        $submissionTimes[] = now()->timestamp;

        Cache::put($timesKey, $submissionTimes, 86400);
        Cache::put($cooldownKey, true, $cooldownSeconds);
        Cache::put($cooldownTimeKey, now()->timestamp, $cooldownSeconds);
        Cache::put($hourlyKey, $hourlyCount + 1, 3600);
        Cache::put($dailyKey, $dailyCount + 1, 86400);

        $response = $next($request);

        $statusCode = $response->getStatusCode();
        $isValidationRedirect = $statusCode === 302 && $request->hasSession() && $request->session()->has('errors');
        $shouldRollback = $statusCode === 422 || $isValidationRedirect;

        if ($shouldRollback) {
            Cache::put($hourlyKey, max(0, (int) Cache::get($hourlyKey, 1) - 1), 3600);
            Cache::put($dailyKey, max(0, (int) Cache::get($dailyKey, 1) - 1), 86400);

            $times = (array) Cache::get($timesKey, []);
            if (! empty($times)) {
                array_pop($times);
                Cache::put($timesKey, $times, 86400);
            }

            Cache::forget($cooldownKey);
            Cache::forget($cooldownTimeKey);

            $this->logAttempt($researcher->id, 'failed', $statusCode, $request);
        } else {
            $succeeded = $statusCode >= 200 && $statusCode < 400;
            $this->logAttempt($researcher->id, $succeeded ? 'completed' : 'failed', $statusCode, $request);
        }

        return $response;
    }

    private function deny(Request $request, string $message, int $status, array $extra = []): Response
    {
        if ($request->expectsJson()) {
            return response()->json(array_merge([
                'message' => $message,
                'error' => $message,
            ], $extra), $status);
        }

        return redirect()->back()->withInput()->with('error', $message);
    }

    private function isDuplicateSubmission(int $researcherId, Request $request): bool
    {
        $title = trim((string) $request->input('study_title', ''));
        if ($title === '') {
            return false;
        }

        $idempotencyKey = trim((string) ($request->header('Idempotency-Key') ?: $request->input('idempotency_key', '')));
        if (
            $idempotencyKey !== ''
            && Protocol::where('researcher_id', $researcherId)
                ->where('idempotency_key', $idempotencyKey)
                ->exists()
        ) {
            // Let controller return the idempotent result cleanly rather than flagging duplicate
            return false;
        }

        return Protocol::where('researcher_id', $researcherId)
            ->where('study_title', $title)
            ->where('created_at', '>=', now()->subDay())
            ->exists();
    }

    /**
     * @return array{0:int, 1:int, 2:?string}
     */
    private function inspectPayloadFiles(Request $request, int $userId, int $maxFileBytes): array
    {
        $count = 0;
        $totalBytes = 0;
        $oversizedName = null;

        $walk = static function ($items) use (&$walk, &$count, &$totalBytes, &$oversizedName, $maxFileBytes): void {
            foreach ($items as $item) {
                if (is_array($item)) {
                    $walk($item);
                } elseif ($item instanceof UploadedFile && $item->isValid()) {
                    $size = (int) $item->getSize();
                    $count++;
                    $totalBytes += $size;
                    if ($size > $maxFileBytes && $oversizedName === null) {
                        $oversizedName = $item->getClientOriginalName();
                    }
                }
            }
        };

        $walk($request->allFiles());

        // Also inspect staged uploads referenced by token in JSON/form payload
        $stagedTokens = collect($request->input('staged_uploads', []))
            ->map(static fn ($entry) => is_array($entry) ? ($entry['token'] ?? null) : (is_string($entry) ? $entry : null))
            ->filter()
            ->unique()
            ->values();

        if ($request->filled('token') && is_string($request->input('token'))) {
            $stagedTokens->push($request->input('token'));
            $stagedTokens = $stagedTokens->unique()->values();
        }

        if ($stagedTokens->isNotEmpty()) {
            $staged = StagedUpload::where('user_id', $userId)
                ->whereIn('token', $stagedTokens->all())
                ->get(['original_filename', 'size_bytes']);

            foreach ($staged as $upload) {
                $size = (int) $upload->size_bytes;
                $count++;
                $totalBytes += $size;
                if ($size > $maxFileBytes && $oversizedName === null) {
                    $oversizedName = $upload->original_filename;
                }
            }
        }

        return [$count, $totalBytes, $oversizedName];
    }

    private function logAttempt(int $researcherId, string $status, int $responseCode, Request $request): void
    {
        try {
            SubmissionAttempt::create([
                'researcher_id' => $researcherId,
                'status' => $status,
                'response_code' => $responseCode,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
            ]);

            $attemptKey = SubmissionRateLimitService::attemptsKey($researcherId);
            $attempts = (array) Cache::get($attemptKey, []);
            $attempts[] = [
                'status' => $status,
                'response_code' => $responseCode,
                'timestamp' => now()->timestamp,
            ];
            Cache::put($attemptKey, array_slice($attempts, -100), 86400);
        } catch (\Throwable $e) {
            Log::warning('Failed to record submission attempt', ['error' => $e->getMessage()]);
        }
    }
}
