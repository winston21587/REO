<?php

namespace App\Http\Controllers\Secretariat;

use App\Http\Controllers\Controller;
use App\Http\Requests\Secretariat\ScreenRevisionRequest;
use App\Models\Protocol;
use App\Services\ProtocolWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use RuntimeException;

class RevisionScreenController extends Controller
{
    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
    ) {}

    public function screen(ScreenRevisionRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('screenRevision', $protocol);

        try {
            $action = (string) $request->validated('action');
            $notes = $request->validated('notes');

            $updated = $this->workflow->screenRevision(
                protocol: $protocol,
                secretariat: $request->user(),
                action: $action,
                notes: $notes !== null ? (string) $notes : null,
            );

            $message = match ($action) {
                'dispatch_reviewers' => "Revision package verified for {$updated->display_code} and dispatched to assigned reviewers.",
                'fast_track_chair' => "Minor revision verified for {$updated->display_code} and fast-tracked to Committee Chair Signatory Desk.",
                default => "Revision package for {$updated->display_code} returned to researcher for missing items.",
            };

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'status' => $updated->status->value,
                    'status_label' => $updated->status->label(),
                ]);
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }
}
