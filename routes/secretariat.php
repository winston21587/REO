<?php

use App\Http\Controllers\Secretariat\AiAssistController;
use App\Http\Controllers\Secretariat\AnalyticsController;
use App\Http\Controllers\Secretariat\DirectoryController;
use App\Http\Controllers\Secretariat\IntakeController;
use App\Http\Controllers\Secretariat\MeetingController;
use App\Http\Controllers\Secretariat\PipelineController;
use App\Http\Controllers\Secretariat\RevisionScreenController;
use App\Http\Controllers\Secretariat\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed', 'role:admin'])
    ->prefix('secretariat')
    ->name('secretariat.')
    ->group(function (): void {
        // Intake Screening, OR & CV Verification
        Route::get('/intake', [IntakeController::class, 'index'])->name('intake');
        Route::post('/protocols/{protocol}/intake/approve', [IntakeController::class, 'approve'])->name('intake.approve');
        Route::post('/protocols/{protocol}/intake/incomplete', [IntakeController::class, 'incomplete'])->name('intake.incomplete');
        Route::post('/protocols/{protocol}/or/verify', [IntakeController::class, 'verifyOr'])->name('or.verify');
        Route::post('/protocols/{protocol}/or/reject', [IntakeController::class, 'rejectOr'])->name('or.reject');
        Route::post('/protocols/{protocol}/cv/verify', [IntakeController::class, 'verifyCv'])->name('cv.verify');
        Route::post('/protocols/{protocol}/cv/invalidate', [IntakeController::class, 'invalidateCv'])->name('cv.invalidate');

        // Unified Protocol Pipeline & Workspace
        Route::get('/pipeline', [PipelineController::class, 'index'])->name('pipeline');
        Route::get('/protocols/{protocol}', [PipelineController::class, 'show'])->name('protocols.show');
        Route::post('/protocols/{protocol}/hardcopy', [PipelineController::class, 'logHardcopy'])->name('protocols.hardcopy');
        Route::post('/protocols/{protocol}/reviewers', [PipelineController::class, 'assignReviewers'])->name('protocols.assign_reviewers');
        Route::post('/protocols/{protocol}/revert', [PipelineController::class, 'revert'])->name('protocols.revert');

        // Revision Completeness Pre-Check
        Route::post('/protocols/{protocol}/revisions/screen', [RevisionScreenController::class, 'screen'])->name('protocols.screen_revision');

        // Committee Meetings & Agenda
        Route::get('/meetings', [MeetingController::class, 'index'])->name('meetings.index');
        Route::post('/meetings', [MeetingController::class, 'store'])->name('meetings.store');
        Route::patch('/meetings/{meeting}', [MeetingController::class, 'update'])->name('meetings.update');
        Route::delete('/meetings/{meeting}', [MeetingController::class, 'destroy'])->name('meetings.destroy');
        Route::post('/meetings/{meeting}/agenda', [MeetingController::class, 'storeAgenda'])->name('meetings.agenda.store');
        Route::delete('/meetings/{meeting}/agenda/{item}', [MeetingController::class, 'destroyAgenda'])->name('meetings.agenda.destroy');

        // Analytics & Institutional Exports (CSV / Word)
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
        Route::get('/analytics/export/csv', [AnalyticsController::class, 'exportCsv'])->name('analytics.csv');
        Route::get('/analytics/export/docx', [AnalyticsController::class, 'exportDocx'])->name('analytics.docx');

        // Researcher Directory (strictly restricted to role=researcher via UserManagementPolicy)
        Route::get('/researchers', [DirectoryController::class, 'index'])->name('directory.index');
        Route::patch('/researchers/{user}', [DirectoryController::class, 'update'])->name('directory.update');
        Route::post('/researchers/{user}/toggle-status', [DirectoryController::class, 'toggleStatus'])->name('directory.toggle');
        Route::delete('/researchers/{user}', [DirectoryController::class, 'destroy'])->name('directory.destroy');
    });

// Editable Weekly Office Schedule (REO Secretariat & Super Admin)
Route::middleware(['auth', 'password.changed', 'role:admin,super_admin'])
    ->prefix('secretariat')
    ->name('secretariat.')
    ->group(function (): void {
        Route::get('/schedule', [ScheduleController::class, 'index'])->name('schedule.index');
        Route::post('/schedule', [ScheduleController::class, 'store'])->name('schedule.store');
        Route::patch('/schedule/{schedule}', [ScheduleController::class, 'update'])->name('schedule.update');
        Route::delete('/schedule/{schedule}', [ScheduleController::class, 'destroy'])->name('schedule.destroy');
    });

// Committee AI Assistants (strictly locked to authenticated Secretariat & Committee Chair)
Route::middleware(['auth', 'password.changed', 'role:admin,chair', 'throttle:30,1,committee_ai'])
    ->prefix('committee/ai')
    ->name('committee.ai.')
    ->group(function (): void {
        Route::post('/recommend-review-type/{protocol}', [AiAssistController::class, 'recommendReviewType'])->name('review_type');
        Route::post('/suggest-reviewers/{protocol}', [AiAssistController::class, 'suggestReviewers'])->name('suggest_reviewers');
    });
