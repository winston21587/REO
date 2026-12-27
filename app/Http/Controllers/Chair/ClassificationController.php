<?php

namespace App\Http\Controllers\Chair;

use App\Enums\ReviewType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Chair\ClassifyProtocolRequest;
use App\Models\Protocol;
use App\Services\ProtocolWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use RuntimeException;

class ClassificationController extends Controller
{
    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
    ) {}

    public function classify(ClassifyProtocolRequest $request, Protocol $protocol): JsonResponse|RedirectResponse
    {
        Gate::authorize('classify', $protocol);

        try {
            $reviewType = ReviewType::from((string) $request->validated('review_type'));

            $updated = $this->workflow->classifyProtocol(
                protocol: $protocol,
                chair: $request->user(),
                reviewType: $reviewType,
                notes: $request->validated('notes'),
            );

            $nextText = $reviewType === ReviewType::Exempt
                ? 'Fast-tracked directly to Ready for Chair Decision.'
                : 'Routed to REO Secretariat for ethics reviewer assignment.';

            $message = "Protocol {$updated->display_code} classified as {$reviewType->label()}. {$nextText}";
            $redirectUrl = route('chair.protocols.show', $updated);

            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'message' => $message,
                    'review_type' => $updated->review_type->value,
                    'status' => $updated->status->value,
                    'status_label' => $updated->status->label(),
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
