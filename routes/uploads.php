<?php

use App\Http\Controllers\Uploads\DocumentServeController;
use App\Http\Controllers\Uploads\ResumableUploadController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Resumable Uploads & Authenticated Document Serving Routes
|--------------------------------------------------------------------------
| Supports Cloudflare R2 presigned PUT/GET and local 2 MB chunked fallback.
*/

Route::middleware(['auth', 'password.changed'])->group(function (): void {
    Route::get('/api/csrf-token', [ResumableUploadController::class, 'csrfToken'])
        ->middleware('throttle:60,1,csrf_token')
        ->name('api.csrf_token');

    Route::post('/api/uploads/init', [ResumableUploadController::class, 'init'])
        ->middleware('throttle:60,1,uploads_init')
        ->name('api.uploads.init');

    Route::put('/api/uploads/{token}/chunk/{index}', [ResumableUploadController::class, 'chunk'])
        ->whereNumber('index')
        ->middleware('throttle:240,1,uploads_chunk')
        ->name('api.uploads.chunk');

    Route::post('/api/uploads/{token}/complete', [ResumableUploadController::class, 'complete'])
        ->middleware('throttle:60,1,uploads_complete')
        ->name('api.uploads.complete');

    Route::delete('/api/uploads/{token}', [ResumableUploadController::class, 'destroy'])
        ->middleware('throttle:60,1,uploads_destroy')
        ->name('api.uploads.destroy');

    Route::get('/documents/{document}/serve', [DocumentServeController::class, 'serve'])
        ->middleware('throttle:120,1,documents_serve')
        ->name('documents.serve');
});
