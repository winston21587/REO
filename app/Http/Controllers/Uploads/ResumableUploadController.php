<?php

namespace App\Http\Controllers\Uploads;

use App\Enums\DocumentScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Uploads\CompleteUploadRequest;
use App\Http\Requests\Uploads\InitUploadRequest;
use App\Models\Protocol;
use App\Models\StagedUpload;
use App\Services\ResumableUploadService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ResumableUploadController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ResumableUploadService $uploadService,
    ) {}

    public function csrfToken(): JsonResponse
    {
        return response()->json([
            'token' => csrf_token(),
        ], 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function init(InitUploadRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (! empty($data['protocol_id'])) {
            $protocol = Protocol::findOrFail((int) $data['protocol_id']);
            $this->authorize('uploadDocument', $protocol);
        }

        if (($data['role_scope'] ?? null) === DocumentScope::ReviewerEvaluation->value) {
            if (! $user->isReviewer() && ! $user->isSecretariat() && ! $user->isChair() && ! $user->isSuperAdmin()) {
                return response()->json([
                    'message' => 'You are not permitted to initialize a reviewer evaluation upload.',
                ], 403);
            }
        }

        try {
            $result = $this->uploadService->initUpload($user, $data);

            return response()->json($result, 201, [
                'Cache-Control' => 'no-store, private',
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function chunk(Request $request, string $token, int $index): JsonResponse
    {
        if (! Str::isUuid($token)) {
            return response()->json(['message' => 'Invalid upload session token.'], 404);
        }

        $staged = StagedUpload::where('token', $token)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $staged) {
            return response()->json(['message' => 'Staged upload session not found.'], 404);
        }

        if ($staged->status !== 'pending' || $staged->isExpired()) {
            return response()->json(['message' => 'Staged upload session has expired.'], 410);
        }

        $rawBytes = $request->hasFile('chunk')
            ? (string) file_get_contents((string) $request->file('chunk')->getRealPath())
            : (string) $request->getContent();

        try {
            $result = $this->uploadService->storeChunk($staged, $index, $rawBytes);

            return response()->json($result, 200, [
                'Cache-Control' => 'no-store, private',
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function complete(CompleteUploadRequest $request, string $token): JsonResponse
    {
        if (! Str::isUuid($token)) {
            return response()->json(['message' => 'Invalid upload session token.'], 404);
        }

        $staged = StagedUpload::where('token', $token)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $staged) {
            return response()->json(['message' => 'Staged upload session not found.'], 404);
        }

        if ($staged->status !== 'completed' && ($staged->status !== 'pending' || $staged->isExpired())) {
            return response()->json(['message' => 'Staged upload session has expired or was cancelled.'], 410);
        }

        try {
            $completed = $this->uploadService->completeUpload($staged, $request->validated('sha256'));

            return response()->json([
                'token' => $completed->token,
                'staged_upload_id' => $completed->id,
                'status' => $completed->status,
                'original_filename' => $completed->original_filename,
                'size_bytes' => $completed->size_bytes,
                'mime_type' => $completed->mime_type,
                'extension' => $completed->extension,
                'sha256' => $completed->sha256,
            ], 200, [
                'Cache-Control' => 'no-store, private',
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function destroy(Request $request, string $token): JsonResponse
    {
        if (! Str::isUuid($token)) {
            return response()->json(['ok' => true, 'token' => $token], 200);
        }

        $staged = StagedUpload::where('token', $token)
            ->where('user_id', $request->user()->id)
            ->first();

        if ($staged && $staged->status !== 'committed') {
            $this->uploadService->cancelUpload($staged);
        }

        return response()->json([
            'ok' => true,
            'token' => $token,
        ], 200, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
