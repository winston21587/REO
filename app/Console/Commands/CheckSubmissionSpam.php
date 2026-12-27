<?php

namespace App\Console\Commands;

use App\Models\Researcher;
use App\Services\SubmissionRateLimitService;
use Illuminate\Console\Command;

class CheckSubmissionSpam extends Command
{
    protected $signature = 'submission:check-spam';

    protected $description = 'Inspect recent submission attempts for suspicious or spam patterns';

    public function handle(): int
    {
        $this->info('Checking submission attempts for suspicious patterns...');

        $suspicious = [];

        Researcher::with('user')->chunkById(100, function ($researchers) use (&$suspicious): void {
            foreach ($researchers as $researcher) {
                $attempts = SubmissionRateLimitService::getRecentAttempts($researcher);
                if (empty($attempts)) {
                    continue;
                }

                $failedCount = count(array_filter($attempts, static fn ($a) => ($a['status'] ?? '') === 'failed'));
                if ($failedCount >= 5) {
                    $suspicious[] = [
                        'researcher' => $researcher,
                        'reason' => "Multiple failed attempts ({$failedCount})",
                        'severity' => 'medium',
                    ];
                }

                $recentCompleted = array_filter(
                    $attempts,
                    static fn ($a) => ($a['status'] ?? '') === 'completed'
                        && (now()->timestamp - (int) ($a['timestamp'] ?? 0)) < 300
                );
                if (count($recentCompleted) >= 3) {
                    $suspicious[] = [
                        'researcher' => $researcher,
                        'reason' => 'Rapid submissions (' . count($recentCompleted) . ' in 5 min)',
                        'severity' => 'high',
                    ];
                }
            }
        });

        if (empty($suspicious)) {
            $this->info('No suspicious submission patterns detected.');

            return self::SUCCESS;
        }

        foreach ($suspicious as $item) {
            $email = $item['researcher']->user?->email ?? 'unknown';
            $this->warn("[{$item['severity']}] {$email} (Researcher #{$item['researcher']->id}) — {$item['reason']}");
        }

        return self::SUCCESS;
    }
}
