<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chair\StoreRecommendationLetterRequest;
use App\Models\Protocol;
use App\Services\DocumentGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Throwable;

class RecommendationLetterController extends Controller
{
    public function __construct(
        private readonly DocumentGeneratorService $documents,
    ) {}

    public function store(StoreRecommendationLetterRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('generateRecommendationLetter', $protocol);

        $validated = $request->validated();
        $moveToWaiting = $request->has('move_to_waiting_for_revision')
            ? $request->boolean('move_to_waiting_for_revision')
            : true;

        try {
            $document = $this->documents->saveRecommendationLetter(
                protocol: $protocol,
                chair: $request->user(),
                data: $validated,
                moveToWaitingForRevision: $moveToWaiting,
            );

            $protocol->refresh();
            $serveUrl = Route::has('documents.serve')
                ? route('documents.serve', $document)
                : url("/documents/{$document->id}/serve");

            $message = "Result of Review / Recommendation Letter (v{$document->version}) issued for {$protocol->display_code}.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'status' => $protocol->status->value,
                    'document' => [
                        'id' => $document->id,
                        'original_filename' => $document->original_filename,
                        'version' => $document->version,
                        'preview_url' => $serveUrl,
                        'download_url' => $serveUrl . '?download=1',
                    ],
                ], 201);
            }

            return back()->with('success', $message);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Failed to generate Recommendation Letter: ' . $e->getMessage(),
                ], 422);
            }

            return back()->with('error', 'Failed to generate Recommendation Letter: ' . $e->getMessage());
        }
    }
}
