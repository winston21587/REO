<?php

namespace App\Http\Controllers\Secretariat;

use App\Http\Controllers\Controller;
use App\Models\Protocol;
use App\Services\AiAssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AiAssistController extends Controller
{
    public function __construct(
        private readonly AiAssistantService $ai,
    ) {}

    public function recommendReviewType(Request $request, Protocol $protocol): JsonResponse
    {
        Gate::authorize('view', $protocol);

        $result = $this->ai->recommendReviewType($protocol->study_title, $protocol);

        // Cache latest AI suggestion on protocol for UI display without altering official review_type
        $protocol->forceFill([
            'ai_suggested_review_type' => $result['review_type'],
            'ai_confidence' => $result['confidence'],
            'ai_reasoning' => $result['reasoning'],
        ])->save();

        return response()->json([
            'suggested_review_type' => $result['review_type_value'],
            'review_type' => $result['review_type_value'],
            'label' => $result['label'],
            'confidence' => $result['confidence'],
            'reasoning' => $result['reasoning'],
            'source' => $result['provider'],
            'provider' => $result['provider'],
            'model' => $result['model'],
        ]);
    }

    public function suggestReviewers(Request $request, Protocol $protocol): JsonResponse
    {
        Gate::authorize('view', $protocol);

        $limit = max(1, min(10, (int) $request->input('limit', 5)));
        $protocol->loadMissing('researcher');

        $result = $this->ai->suggestReviewers($protocol->study_title, $protocol, $limit);

        return response()->json([
            'recommended' => $result['recommended'],
            'suggestions' => $result['candidates'],
            'source' => $result['provider'],
            'model' => $result['model'],
        ]);
    }
}
