<?php

namespace App\Http\Controllers\Chair;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chair\IssueVerdictRequest;
use App\Http\Requests\Chair\SaveSynthesisRequest;
use App\Models\Protocol;
use App\Services\ProtocolWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use RuntimeException;

class DeliberationController extends Controller
{
    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
    ) {}

    public function saveSynthesis(SaveSynthesisRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('view', $protocol);

        try {
            $updated = $this->workflow->saveChairSynthesisNotes(
                protocol: $protocol,
                chair: $request->user(),
                notes: $request->resolvedNotes(),
            );

            $message = 'Chair deliberation synthesis notes saved.';

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'saved' => true,
                    'message' => $message,
                    'chair_synthesis_notes' => $updated->chair_synthesis_notes,
                    'updated_at' => $updated->updated_at?->toIso8601String(),
                ]);
            }

            return back()->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function issueVerdict(IssueVerdictRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('issueVerdict', $protocol);

        try {
            $decision = (string) $request->validated('decision');
            $deadline = $request->filled('revision_deadline')
                ? Carbon::parse((string) $request->validated('revision_deadline'))
                : null;

            $updated = $this->workflow->issueChairVerdict(
                protocol: $protocol,
                chair: $request->user(),
                verdict: $decision,
                synthesisNotes: $request->resolvedSynthesisNotes(),
                revisionDeadline: $deadline,
            );

            $message = match ($decision) {
                'approved' => 'Protocol approved! You can now generate and seal the Ethics Clearance Certificate & Cover Letter below.',
                'modifications_required' => "Protocol {$updated->display_code} marked as Modifications Required and researcher notified.",
                default => "Protocol {$updated->display_code} DISAPPROVED and rationale recorded.",
            };

            $redirectUrl = $decision === 'approved'
                ? route('chair.protocols.show', ['protocol' => $updated, 'tab' => 'letters'])
                : route('chair.protocols.show', $updated);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'status' => $updated->status->value,
                    'status_label' => $updated->status->label(),
                    'chair_decision' => $updated->chair_decision,
                    'redirect_url' => $redirectUrl,
                ]);
            }

            return redirect($redirectUrl)->with('success', $message);
        } catch (InvalidArgumentException|RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }
}
