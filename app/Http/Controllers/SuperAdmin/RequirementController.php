<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreRequirementRequest;
use App\Http\Requests\SuperAdmin\UpdateRequirementRequest;
use App\Models\DocumentRequirement;
use App\Models\ProtocolAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RequirementController extends Controller
{
    public function index(): View
    {
        $requirements = DocumentRequirement::query()
            ->withCount('documents')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $extensionsByType = (array) config('reo.uploads.allowed_extensions_by_type', [
            'PDF' => ['pdf'],
            'Word' => ['doc', 'docx'],
            'Others' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
            'PDF,Others' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        ]);

        return view('super_admin.requirements', [
            'requirements' => $requirements,
            'allowedFileTypes' => array_keys($extensionsByType),
            'extensionsByType' => $extensionsByType,
            'totalRequirements' => $requirements->count(),
            'mandatoryCount' => $requirements->where('is_mandatory', true)->where('is_active', true)->count(),
            'reviewerRestrictedCount' => $requirements->where('is_viewable_for_reviewer', false)->count(),
        ]);
    }

    public function store(StoreRequirementRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $requirement = DB::transaction(function () use ($request, $validated, $actor): DocumentRequirement {
            $slug = $validated['slug'] ?: $this->generateUniqueSlug($validated['name']);
            $isViewable = $request->has('is_viewable_for_reviewer')
                ? $request->boolean('is_viewable_for_reviewer')
                : true;
            $isDownloadable = $isViewable
                ? ($request->has('is_downloadable_for_reviewer') ? $request->boolean('is_downloadable_for_reviewer') : true)
                : false;

            $nextSort = array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : ((int) DocumentRequirement::query()->max('sort_order') + 1);

            $created = DocumentRequirement::create([
                'slug' => $slug,
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'file_type' => $validated['file_type'],
                'is_mandatory' => $request->has('is_mandatory') ? $request->boolean('is_mandatory') : true,
                'is_multiple' => $request->boolean('is_multiple', false),
                'is_viewable_for_reviewer' => $isViewable,
                'is_downloadable_for_reviewer' => $isDownloadable,
                'sort_order' => $nextSort,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'requirement_created',
                'from_status' => null,
                'to_status' => $created->file_type,
                'description' => sprintf('Created document requirement "%s" (%s).', $created->name, $created->file_type),
                'metadata' => [
                    'requirement_id' => $created->id,
                    'slug' => $created->slug,
                    'is_mandatory' => $created->is_mandatory,
                    'is_viewable_for_reviewer' => $created->is_viewable_for_reviewer,
                    'is_downloadable_for_reviewer' => $created->is_downloadable_for_reviewer,
                ],
                'ip_address' => $request->ip(),
            ]);

            return $created;
        });

        $message = "Document requirement \"{$requirement->name}\" created successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'requirement' => $requirement], 201);
        }

        return redirect()->route('super_admin.requirements.index')->with('success', $message);
    }

    public function update(UpdateRequirementRequest $request, DocumentRequirement $requirement): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($request, $validated, $actor, $requirement): void {
            $isViewable = $request->has('is_viewable_for_reviewer')
                ? $request->boolean('is_viewable_for_reviewer')
                : $requirement->is_viewable_for_reviewer;

            $isDownloadable = $isViewable
                ? ($request->has('is_downloadable_for_reviewer')
                    ? $request->boolean('is_downloadable_for_reviewer')
                    : $requirement->is_downloadable_for_reviewer)
                : false;

            $requirement->update([
                'slug' => $validated['slug'] ?: $requirement->slug,
                'name' => $validated['name'],
                'description' => array_key_exists('description', $validated)
                    ? $validated['description']
                    : $requirement->description,
                'file_type' => $validated['file_type'],
                'is_mandatory' => $request->has('is_mandatory')
                    ? $request->boolean('is_mandatory')
                    : $requirement->is_mandatory,
                'is_multiple' => $request->has('is_multiple')
                    ? $request->boolean('is_multiple')
                    : $requirement->is_multiple,
                'is_viewable_for_reviewer' => $isViewable,
                'is_downloadable_for_reviewer' => $isDownloadable,
                'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                    ? (int) $validated['sort_order']
                    : $requirement->sort_order,
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $requirement->is_active,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'requirement_updated',
                'from_status' => null,
                'to_status' => $requirement->file_type,
                'description' => sprintf('Updated document requirement "%s" (%s).', $requirement->name, $requirement->file_type),
                'metadata' => [
                    'requirement_id' => $requirement->id,
                    'slug' => $requirement->slug,
                    'is_mandatory' => $requirement->is_mandatory,
                    'is_viewable_for_reviewer' => $requirement->is_viewable_for_reviewer,
                    'is_downloadable_for_reviewer' => $requirement->is_downloadable_for_reviewer,
                    'is_active' => $requirement->is_active,
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        $message = "Document requirement \"{$requirement->name}\" updated successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'requirement' => $requirement->fresh()]);
        }

        return redirect()->route('super_admin.requirements.index')->with('success', $message);
    }

    public function destroy(Request $request, DocumentRequirement $requirement): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $name = $requirement->name;

        DB::transaction(function () use ($request, $actor, $requirement): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'requirement_deleted',
                'from_status' => $requirement->file_type,
                'to_status' => 'deleted',
                'description' => sprintf('Deleted document requirement "%s" (%s).', $requirement->name, $requirement->slug),
                'metadata' => [
                    'requirement_id' => $requirement->id,
                    'slug' => $requirement->slug,
                ],
                'ip_address' => $request->ip(),
            ]);

            $requirement->delete();
        });

        $message = "Document requirement \"{$name}\" deleted successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('super_admin.requirements.index')->with('success', $message);
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($name) ?: 'requirement', 90, '');
        $candidate = $base;
        $counter = 2;

        while (DocumentRequirement::query()
            ->where('slug', $candidate)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $candidate = Str::limit($base, 85, '') . '-' . $counter;
            $counter++;
        }

        return $candidate;
    }
}
