<?php

namespace App\Console\Commands;

use App\Models\Researcher;
use App\Services\SubmissionRateLimitService;
use Illuminate\Console\Command;

class ResetSubmissionLimits extends Command
{
    protected $signature = 'submission:reset-limits {researcher_id}';

    protected $description = 'Reset submission rate limits for a specific researcher';

    public function handle(): int
    {
        $researcher = Researcher::with('user')->find($this->argument('researcher_id'));

        if (! $researcher) {
            $this->error('Researcher not found.');

            return self::FAILURE;
        }

        SubmissionRateLimitService::resetLimits($researcher);

        $email = $researcher->user?->email ?? "Researcher #{$researcher->id}";
        $this->info("Rate limits reset for {$email}.");

        return self::SUCCESS;
    }
}
