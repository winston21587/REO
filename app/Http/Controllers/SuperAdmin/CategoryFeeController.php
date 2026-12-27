<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\OrStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreCategoryFeeRequest;
use App\Http\Requests\SuperAdmin\UpdateCategoryFeeRequest;
use App\Models\Protocol;
use App\Models\ProtocolAuditLog;
use App\Models\ResearchCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CategoryFeeController extends Controller
{
    public function index(): View
    {
        $categories = ResearchCategory::query()
            ->withCount('protocols')
            ->orderBy('classification')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $groupedCategories = $categories->groupBy('classification');

        $verifiedRevenue = (float) Protocol::query()
            ->where('or_status', OrStatus::Verified->value)
            ->sum('category_fee_snapshot');

        $pendingRevenue = (float) Protocol::query()
            ->where('or_status', OrStatus::Pending->value)
            ->sum('category_fee_snapshot');

        $verifiedOrCount = Protocol::query()
            ->where('or_status', OrStatus::Verified->value)
            ->count();

        return view('super_admin.fees', [
            'categories' => $categories,
            'groupedCategories' => $groupedCategories,
            'classifications' => StoreCategoryFeeRequest::CLASSIFICATIONS,
            'verifiedRevenue' => $verifiedRevenue,
            'pendingRevenue' => $pendingRevenue,
            'verifiedOrCount' => $verifiedOrCount,
            'totalCategories' => $categories->count(),
            'activeCategories' => $categories->where('is_active', true)->count(),
        ]);
    }

    public function store(StoreCategoryFeeRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $category = DB::transaction(function () use ($request, $validated, $actor): ResearchCategory {
            $nextSort = array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : ((int) ResearchCategory::query()->max('sort_order') + 1);

            $created = ResearchCategory::create([
                'classification' => $validated['classification'],
                'name' => $validated['name'],
                'fee' => number_format((float) $validated['fee'], 2, '.', ''),
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
                'sort_order' => $nextSort,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'category_fee_created',
                'from_status' => null,
                'to_status' => $created->is_active ? 'active' : 'inactive',
                'description' => sprintf(
                    'Created fee category "%s" (%s) at PHP %s.',
                    $created->name,
                    $created->classification,
                    number_format((float) $created->fee, 2)
                ),
                'metadata' => [
                    'category_id' => $created->id,
                    'classification' => $created->classification,
                    'fee' => (float) $created->fee,
                ],
                'ip_address' => $request->ip(),
            ]);

            return $created;
        });

        $message = "Fee category \"{$category->name}\" created successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'category' => $category], 201);
        }

        return redirect()->route('super_admin.fees.index')->with('success', $message);
    }

    public function update(UpdateCategoryFeeRequest $request, ResearchCategory $category): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($request, $validated, $actor, $category): void {
            $oldFee = (float) $category->fee;

            $category->update([
                'classification' => $validated['classification'],
                'name' => $validated['name'],
                'fee' => number_format((float) $validated['fee'], 2, '.', ''),
                'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                    ? (int) $validated['sort_order']
                    : $category->sort_order,
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $category->is_active,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'category_fee_updated',
                'from_status' => number_format($oldFee, 2, '.', ''),
                'to_status' => number_format((float) $category->fee, 2, '.', ''),
                'description' => sprintf(
                    'Updated fee category "%s" (%s) to PHP %s.',
                    $category->name,
                    $category->classification,
                    number_format((float) $category->fee, 2)
                ),
                'metadata' => [
                    'category_id' => $category->id,
                    'old_fee' => $oldFee,
                    'new_fee' => (float) $category->fee,
                    'is_active' => $category->is_active,
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        $message = "Fee category \"{$category->name}\" updated successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'category' => $category->fresh()]);
        }

        return redirect()->route('super_admin.fees.index')->with('success', $message);
    }

    public function destroy(Request $request, ResearchCategory $category): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $name = $category->name;

        DB::transaction(function () use ($request, $actor, $category): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'category_fee_deleted',
                'from_status' => $category->classification,
                'to_status' => 'deleted',
                'description' => sprintf(
                    'Deleted fee category "%s" (%s, PHP %s).',
                    $category->name,
                    $category->classification,
                    number_format((float) $category->fee, 2)
                ),
                'metadata' => [
                    'category_id' => $category->id,
                    'name' => $category->name,
                    'classification' => $category->classification,
                    'fee' => (float) $category->fee,
                ],
                'ip_address' => $request->ip(),
            ]);

            $category->delete();
        });

        $message = "Fee category \"{$name}\" deleted successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('super_admin.fees.index')->with('success', $message);
    }
}
