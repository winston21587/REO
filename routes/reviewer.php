<?php

use App\Http\Controllers\Reviewer\DashboardController;
use App\Http\Controllers\Reviewer\EvaluationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'password.changed', 'role:reviewer'])
    ->prefix('reviewer')
    ->name('reviewer.')
    ->group(function (): void {
        // Reviewer Dashboard & Committee Meetings
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/meetings', [DashboardController::class, 'meetings'])->name('meetings.index');
        Route::post('/meetings/{meeting}/rsvp', [DashboardController::class, 'rsvpMeeting'])->name('meetings.rsvp');

        // Protocol Evaluation Workspace (Blind-safe & Policy-enforced)
        Route::get('/protocols/{protocol}', [EvaluationController::class, 'show'])->name('protocols.show');
        Route::post('/protocols/{protocol}/documents/{document}/remark', [EvaluationController::class, 'saveRemark'])->name('protocols.remark');
        Route::post('/protocols/{protocol}/evaluations/attach', [EvaluationController::class, 'attachEvaluation'])->name('protocols.attach_evaluation');
        Route::delete('/protocols/{protocol}/evaluations/{document}', [EvaluationController::class, 'deleteEvaluation'])->name('protocols.delete_evaluation');
        Route::post('/protocols/{protocol}/complete', [EvaluationController::class, 'complete'])->name('protocols.complete');
    });
