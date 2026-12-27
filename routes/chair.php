<?php

use App\Http\Controllers\Chair\CertificateController;
use App\Http\Controllers\Chair\ClassificationController;
use App\Http\Controllers\Chair\DeliberationController;
use App\Http\Controllers\Chair\RecommendationLetterController;
use App\Http\Controllers\Chair\SignatoryDeskController;
use App\Http\Controllers\Secretariat\RecommendationLetterController as CommitteeRecommendationLetterController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed', 'role:chair'])
    ->prefix('chair')
    ->name('chair.')
    ->group(function (): void {
        // Chair Signatory Desk & Protocol Deliberation Workspace
        Route::get('/desk', [SignatoryDeskController::class, 'index'])->name('desk');
        Route::get('/protocols/{protocol}', [SignatoryDeskController::class, 'show'])->name('protocols.show');

        // Read-Only Committee Meetings & Chair RSVP
        Route::get('/meetings', [SignatoryDeskController::class, 'meetings'])->name('meetings.index');
        Route::post('/meetings/{meeting}/rsvp', [SignatoryDeskController::class, 'rsvpMeeting'])->name('meetings.rsvp');

        // Review Type Classification (Exempt / Expedited / Full Board)
        Route::post('/protocols/{protocol}/classify', [ClassificationController::class, 'classify'])->name('protocols.classify');

        // Deliberation Synthesis & Final Ethical Verdict
        Route::post('/protocols/{protocol}/synthesis', [DeliberationController::class, 'saveSynthesis'])->name('protocols.synthesis');
        Route::post('/protocols/{protocol}/verdict', [DeliberationController::class, 'issueVerdict'])->name('protocols.verdict');

        // Official UTF-8 Recommendation Letter & Ethics Clearance Certificate Studio
        Route::post('/protocols/{protocol}/recommendation-letter', [RecommendationLetterController::class, 'store'])->name('protocols.recommendation_letter');
        Route::post('/protocols/{protocol}/certificate', [CertificateController::class, 'store'])->name('protocols.certificate');
    });

// Shared Committee Recommendation Letter Issuance (Permits BOTH REO Secretariat and REO Chair)
Route::middleware(['auth', 'password.changed', 'role:admin,chair'])
    ->prefix('committee')
    ->name('committee.')
    ->group(function (): void {
        Route::post('/protocols/{protocol}/recommendation-letter', [CommitteeRecommendationLetterController::class, 'store'])
            ->name('protocols.recommendation_letter');
    });
