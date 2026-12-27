<?php

use App\Services\ResumableUploadService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reo:cleanup-staged-uploads', function (ResumableUploadService $uploads) {
    $cleaned = $uploads->cleanupExpired();
    $this->info("Cleaned {$cleaned} expired staged upload(s).");
})->purpose('Purge expired staged uploads and orphaned chunk directories');

Schedule::command('reo:cleanup-staged-uploads')->hourly()->withoutOverlapping();
Schedule::command('submission:check-spam')->dailyAt('02:00');
