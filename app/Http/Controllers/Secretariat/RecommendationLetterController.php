<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\ProtocolStatus;
use App\Http\Controllers\Controller;
use App\Models\Protocol;
use App\Services\DocumentGeneratorService;
use App\Services\ProtocolWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Throwable;

class RecommendationLetterController extends Controller
{
    public function __construct(
        private readonly DocumentGeneratorService $documents,
        private readonly ProtocolWorkflowService $workflow,
    ) {}

    public function store(Request $request, Protocol $protocol): JsonResponse|RedirectResponse|Response
    {
        $user = $request->user();
        if (! $user?->is_active || ! ($user->isSecretariat() || $user->isChair())) {
            Gate::authorize('sendRecommendationLetter', $protocol);
        }

        // Recommendation Letters are ONLY permitted AFTER reviewers finish evaluating.
        if (! in_array($protocol->status, [
            ProtocolStatus::ReadyForChairDecision,
            ProtocolStatus::WaitingForRevision,
        ], true)) {
            Gate::authorize('sendRecommendationLetter', $protocol);
        }

        // Max 1 Recommendation Letter per review round
        if ($this->workflow->hasRecommendationLetterForCurrentRound($protocol)) {
            $round = (int) $protocol->current_revision_round;
            $message = "Recommendation Letter Already Issued for Round {$round}. A new letter can only be generated after the researcher submits a new revision round and reviewers complete re-evaluation.";

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $message,
                ], 422);
            }

            return back()->with('error', $message);
        }

        // Secretariat should not generate Recommendation Letters when all assigned reviewers unanimously recommended Approval
        if (
            $user->isSecretariat()
            && $protocol->status === ProtocolStatus::ReadyForChairDecision
            && $this->workflow->allAssignedReviewersApproved($protocol)
        ) {
            $message = 'All assigned reviewers recommended Approval. This protocol is queued on the REO Chair Signatory Desk for final approval and clearance issuance.';

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $message,
                ], 422);
            }

            return back()->with('error', $message);
        }

        Gate::authorize('sendRecommendationLetter', $protocol);

        $validated = $request->validate([
            'action' => ['nullable', 'string', 'in:save,preview'],
            'title' => ['nullable', 'string', 'max:500'],
            'review_type' => ['nullable', 'string', 'max:100'],
            'num_sets' => ['nullable', 'string', 'max:50'],
            'envelope_type' => ['nullable', 'string', 'max:100'],
            'extra_notes' => ['nullable', 'string', 'max:10000'],
            'ethics_review_1' => ['nullable', 'array'],
            'ethics_review_1.*' => ['string', 'in:1,2,3,4,5,6'],
            'ethics_review_2' => ['nullable', 'array'],
            'ethics_review_2.*' => ['string', 'in:1,2,3,4,5,6,7,8,9,10,11,12,13'],
            'recommended_actions' => ['nullable', 'array'],
            'recommended_actions.*' => ['string', 'in:1,2'],
            'deadline' => ['nullable', 'date', 'after_or_equal:today'],
            'move_to_waiting_for_revision' => ['nullable', 'boolean'],
        ]);

        if (trim((string) ($validated['envelope_type'] ?? '')) === '') {
            $validated['envelope_type'] = 'Brown';
        }

        if (($validated['action'] ?? 'save') === 'preview') {
            try {
                $pdfBytes = $this->documents->renderRecommendationLetterPdf($protocol, $validated);

                return response($pdfBytes, 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="Preview_Result_of_Review.pdf"',
                    'Cache-Control' => 'no-store, private',
                ]);
            } catch (Throwable $e) {
                return back()->with('error', 'Failed to preview Recommendation Letter: ' . $e->getMessage());
            }
        }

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

            $statusSuffix = $protocol->status->value === 'waiting_for_revision'
                ? ' Protocol transitioned to Waiting for Revision and researcher notified.'
                : ' Researcher notified.';

            $message = "Result of Review / Recommendation Letter (v{$document->version}) issued for {$protocol->display_code}.{$statusSuffix}";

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
