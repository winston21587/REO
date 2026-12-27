<?php

namespace App\Services;

use App\Models\Researcher;
use App\Models\SubmissionAttempt;
use Illuminate\Support\Facades\Cache;

class SubmissionRateLimitService
{
    public static function cooldownKey(int $researcherId): string
    {
        return "submission_cooldown:{$researcherId}";
    }

    public static function cooldownTimeKey(int $researcherId): string
    {
        return "submission_cooldown_time:{$researcherId}";
    }

    public static function hourlyKey(int $researcherId): string
    {
        return "submission_hourly:{$researcherId}";
    }

    public static function dailyKey(int $researcherId): string
    {
        return "submission_daily:{$researcherId}";
    }

    public static function timesKey(int $researcherId): string
    {
        return "submission_times:{$researcherId}";
    }

    public static function attemptsKey(int $researcherId): string
    {
        return "submission_attempts:{$researcherId}";
    }

    public static function getSubmissionStatus(Researcher $researcher): array
    {
        $researcherId = $researcher->id;
        $hourlyLimit = (int) config('reo.rate_limits.hourly_max', 10);
        $dailyLimit = (int) config('reo.rate_limits.daily_max', 30);
        $cooldownSeconds = (int) config('reo.rate_limits.cooldown_seconds', 5);

        $submissionTimes = (array) Cache::get(self::timesKey($researcherId), []);
        $now = now()->timestamp;

        $hourlyResetSeconds = 3600;
        $dailyResetSeconds = 86400;

        foreach ($submissionTimes as $timestamp) {
            $age = $now - (int) $timestamp;
            if ($age < 3600) {
                $hourlyResetSeconds = min($hourlyResetSeconds, max(0, 3600 - $age));
            }
            if ($age < 86400) {
                $dailyResetSeconds = min($dailyResetSeconds, max(0, 86400 - $age));
            }
        }

        $cooldownResetSeconds = 0;
        $cooldownTimestamp = Cache::get(self::cooldownTimeKey($researcherId));
        if ($cooldownTimestamp !== null) {
            $cooldownResetSeconds = max(0, $cooldownSeconds - ($now - (int) $cooldownTimestamp));
        }

        $hourlyCurrent = (int) Cache::get(self::hourlyKey($researcherId), 0);
        $dailyCurrent = (int) Cache::get(self::dailyKey($researcherId), 0);

        return [
            'hourly' => [
                'limit' => $hourlyLimit,
                'current' => $hourlyCurrent,
                'remaining' => max(0, $hourlyLimit - $hourlyCurrent),
                'resets_in_seconds' => $hourlyResetSeconds,
            ],
            'daily' => [
                'limit' => $dailyLimit,
                'current' => $dailyCurrent,
                'remaining' => max(0, $dailyLimit - $dailyCurrent),
                'resets_in_seconds' => $dailyResetSeconds,
            ],
            'files' => [
                'max_per_submission' => (int) config('reo.uploads.max_files_per_submission', 20),
                'max_file_size_mb' => (int) config('reo.uploads.max_file_size_mb', 25),
                'max_size_mb' => (int) config('reo.uploads.max_total_size_mb', 150),
            ],
            'is_in_cooldown' => Cache::has(self::cooldownKey($researcherId)),
            'cooldown_resets_in_seconds' => $cooldownResetSeconds,
        ];
    }

    public static function getRecentAttempts(Researcher $researcher): array
    {
        $cached = Cache::get(self::attemptsKey($researcher->id));
        if (is_array($cached) && ! empty($cached)) {
            return $cached;
        }

        return SubmissionAttempt::where('researcher_id', $researcher->id)
            ->where('created_at', '>=', now()->subDay())
            ->orderBy('created_at')
            ->limit(100)
            ->get(['status', 'response_code', 'created_at'])
            ->map(static fn (SubmissionAttempt $a): array => [
                'status' => $a->status,
                'response_code' => $a->response_code,
                'timestamp' => $a->created_at?->timestamp ?? now()->timestamp,
            ])
            ->all();
    }

    public static function canSubmit(Researcher $researcher): array
    {
        $status = self::getSubmissionStatus($researcher);
        $reasons = [];

        if ($status['is_in_cooldown']) {
            $reasons[] = 'Please wait a few seconds before submitting again.';
        }
        if ($status['hourly']['current'] >= $status['hourly']['limit']) {
            $reasons[] = "Hourly submission limit reached ({$status['hourly']['limit']} per hour).";
        }
        if ($status['daily']['current'] >= $status['daily']['limit']) {
            $reasons[] = "Daily submission limit reached ({$status['daily']['limit']} per 24 hours).";
        }

        return [
            'can_submit' => empty($reasons),
            'status' => $status,
            'reasons' => $reasons,
        ];
    }

    public static function resetLimits(Researcher $researcher): void
    {
        $id = $researcher->id;
        Cache::forget(self::hourlyKey($id));
        Cache::forget(self::dailyKey($id));
        Cache::forget(self::cooldownKey($id));
        Cache::forget(self::cooldownTimeKey($id));
        Cache::forget(self::timesKey($id));
        Cache::forget(self::attemptsKey($id));
    }
}
