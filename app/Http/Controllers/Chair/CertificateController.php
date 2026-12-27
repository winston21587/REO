<?php

namespace App\Http\Controllers\Chair;

use App\Enums\ProtocolStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chair\IssueCertificateRequest;
use App\Models\Protocol;
use App\Services\DocumentGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Throwable;

class CertificateController extends Controller
{
    public function __construct(
        private readonly DocumentGeneratorService $documents,
    ) {}

    public function store(IssueCertificateRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('issueCertificate', $protocol);

        if ($protocol->status !== ProtocolStatus::Approved) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Protocol must have an Approved verdict before a Clearance Certificate can be issued.',
                ], 403);
            }

            abort(403, 'Protocol must have an Approved verdict before a Clearance Certificate can be issued.');
        }

        try {
            $result = $this->documents->issueClearancePackage(
                protocol: $protocol,
                chair: $request->user(),
                payload: $request->validated(),
            );

            $updated = $result['protocol'];
            $coverDoc = $result['cover_letter'];
            $certDoc = $result['certificate'];

            $coverUrl = Route::has('documents.serve')
                ? route('documents.serve', $coverDoc)
                : url("/documents/{$coverDoc->id}/serve");
            $certUrl = Route::has('documents.serve')
                ? route('documents.serve', $certDoc)
                : url("/documents/{$certDoc->id}/serve");

            $message = "{$updated->review_type->certificateTitle()} & Cover Letter ({$updated->reoc_code}) issued and released to researcher.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'reoc_code' => $updated->reoc_code,
                    'approved_at' => $updated->approved_at?->toDateString(),
                    'expires_at' => $updated->expires_at?->toDateString(),
                    'cover_letter' => [
                        'id' => $coverDoc->id,
                        'original_filename' => $coverDoc->original_filename,
                        'preview_url' => $coverUrl,
                        'download_url' => $coverUrl . '?download=1',
                    ],
                    'certificate' => [
                        'id' => $certDoc->id,
                        'original_filename' => $certDoc->original_filename,
                        'preview_url' => $certUrl,
                        'download_url' => $certUrl . '?download=1',
                    ],
                ], 201);
            }

            return back()->with('success', $message);
        } catch (Throwable $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Failed to issue Clearance Certificate package: ' . $e->getMessage(),
                ], 422);
            }

            return back()->with('error', 'Failed to issue Clearance Certificate package: ' . $e->getMessage());
        }
    }
}
