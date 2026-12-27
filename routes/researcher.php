<?php

use App\Http\Controllers\Researcher\DashboardController;
use App\Http\Controllers\Researcher\ProtocolSubmissionController;
use App\Http\Controllers\Researcher\RevisionWorkspaceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Researcher Portal Routes
|--------------------------------------------------------------------------
*/

Route::prefix('researcher')
    ->name('researcher.')
    ->middleware(['auth', 'password.changed', 'role:researcher'])
    ->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->name('dashboard');

        Route::get('/protocols/create', [ProtocolSubmissionController::class, 'create'])
            ->name('protocols.create');

        Route::post('/protocols', [ProtocolSubmissionController::class, 'store'])
            ->middleware('rate_limit_submissions')
            ->name('protocols.store');

        Route::get('/protocols/{protocol}', [RevisionWorkspaceController::class, 'show'])
            ->name('protocols.show');

        Route::post('/protocols/{protocol}/documents/attach', [RevisionWorkspaceController::class, 'attachDocument'])
            ->middleware('throttle:60,1,researcher_attach')
            ->name('protocols.documents.attach');

        Route::delete('/protocols/{protocol}/documents/{document}', [RevisionWorkspaceController::class, 'destroyDocument'])
            ->middleware('throttle:60,1,researcher_delete_doc')
            ->name('protocols.documents.destroy');

        Route::post('/protocols/{protocol}/revisions/submit', [RevisionWorkspaceController::class, 'submitRevision'])
            ->middleware('throttle:15,1,researcher_revision')
            ->name('protocols.revisions.submit');

        Route::post('/protocols/{protocol}/or', [RevisionWorkspaceController::class, 'storeOr'])
            ->middleware('throttle:15,1,researcher_or')
            ->name('protocols.or.store');

        Route::post('/protocols/{protocol}/cv-correction', [RevisionWorkspaceController::class, 'correctCv'])
            ->middleware('throttle:15,1,researcher_cv')
            ->name('protocols.cv.correct');
    });
