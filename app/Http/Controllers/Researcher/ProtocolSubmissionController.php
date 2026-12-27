<?php

namespace App\Http\Controllers\Researcher;

use App\Http\Controllers\Controller;
use App\Http\Requests\Researcher\StoreProtocolRequest;
use App\Models\DocumentRequirement;
use App\Models\Protocol;
use App\Models\ResearchCategory;
use App\Services\ProtocolWorkflowService;
use App\Services\SubmissionRateLimitService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class ProtocolSubmissionController extends Controller
{
    use AuthorizesRequests;

    public function __construct(
        private readonly ProtocolWorkflowService $workflow,
    ) {}

    public function create(Request $request): View
    {
        $this->authorize('create', Protocol::class);

        $user = $request->user();
        $researcher = $user->researcher;

        $requirements = DocumentRequirement::active()->get();
        $categories = ResearchCategory::active()->get();
        $categoriesByClassification = $categories->groupBy('classification');

        $requirementsJson = $requirements->map(static fn (DocumentRequirement $req): array => [
            'id' => $req->id,
            'slug' => $req->slug,
            'name' => $req->name,
            'description' => $req->description,
            'file_type' => $req->file_type,
            'allowed_extensions' => $req->allowedExtensions(),
            'is_mandatory' => (bool) $req->is_mandatory,
            'is_multiple' => (bool) $req->is_multiple,
            'sort_order' => (int) $req->sort_order,
        ])->values()->all();

        $categoriesJson = $categories->map(static fn (ResearchCategory $cat): array => [
            'id' => $cat->id,
            'classification' => $cat->classification,
            'name' => $cat->name,
            'fee' => (float) $cat->fee,
        ])->values()->all();

        $quotaStatus = SubmissionRateLimitService::getSubmissionStatus($researcher);
        $canSubmitCheck = SubmissionRateLimitService::canSubmit($researcher);

        $researchTypes = [
            'Quantitative',
            'Qualitative',
            'Mixed Methods',
            'Clinical / Biomedical',
            'Social / Behavioral',
            'Educational',
            'Action Research',
            'Other',
        ];

        $uploadLimits = [
            'maxFileBytes' => (int) config('reo.uploads.max_file_size_bytes', 25 * 1024 * 1024),
            'maxFileMb' => (int) config('reo.uploads.max_file_size_mb', 25),
            'maxTotalBytes' => (int) config('reo.uploads.max_total_size_bytes', 150 * 1024 * 1024),
            'maxTotalMb' => (int) config('reo.uploads.max_total_size_mb', 150),
            'maxFiles' => (int) config('reo.uploads.max_files_per_submission', 20),
            'defaultChunkBytes' => (int) config('reo.uploads.local_chunk_size_bytes', 2 * 1024 * 1024),
        ];

        return view('researcher.submit', [
            'requirements' => $requirements,
            'categories' => $categories,
            'categoriesByClassification' => $categoriesByClassification,
            'requirementsJson' => $requirementsJson,
            'categoriesJson' => $categoriesJson,
            'researchTypes' => $researchTypes,
            'quotaStatus' => $quotaStatus,
            'canSubmitCheck' => $canSubmitCheck,
            'uploadLimits' => $uploadLimits,
            'userId' => $user->id,
        ]);
    }

    public function store(StoreProtocolRequest $request): JsonResponse|RedirectResponse
    {
        $this->authorize('create', Protocol::class);

        $researcher = $request->user()->researcher;
        $validated = $request->validated();

        $metadata = [
            'study_title' => $validated['study_title'],
            'research_category_id' => (int) $validated['research_category_id'],
            'research_type' => $validated['research_type'],
            'adviser_name' => $validated['adviser_name'] ?? null,
            'or_number' => $validated['or_number'] ?? null,
        ];

        $stagedEntries = array_map(
            static fn (array $entry): array => [
                'token' => (string) $entry['token'],
                'document_requirement_id' => isset($entry['document_requirement_id'])
                    ? (int) $entry['document_requirement_id']
                    : null,
                'role_scope' => $entry['role_scope'] ?? null,
            ],
            $validated['staged_uploads']
        );

        $idempotencyKey = $validated['idempotency_key'] ?? null;

        try {
            $protocol = $this->workflow->submitInitialProtocol(
                researcher: $researcher,
                data: $metadata,
                stagedEntries: $stagedEntries,
                idempotencyKey: $idempotencyKey,
            );
        } catch (InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => [
                        'staged_uploads' => [$e->getMessage()],
                    ],
                ], 422);
            }

            return redirect()
                ->back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        $redirectUrl = route('researcher.protocols.show', $protocol);

        if ($request->expectsJson()) {
            return response()->json([
                'protocol_id' => $protocol->id,
                'protocol_code' => $protocol->display_code,
                'status' => $protocol->status->value,
                'message' => "Protocol {$protocol->display_code} has been submitted for REO Secretariat intake screening.",
                'redirect_url' => $redirectUrl,
            ], 201);
        }

        return redirect()
            ->to($redirectUrl)
            ->with('success', "Protocol {$protocol->display_code} has been submitted for REO Secretariat intake screening.");
    }
}
