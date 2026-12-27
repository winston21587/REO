<?php

namespace App\Http\Controllers\Secretariat;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Secretariat\UpdateResearcherRequest;
use App\Models\College;
use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DirectoryController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'all');
        if (! in_array($statusFilter, ['all', 'active', 'inactive'], true)) {
            $statusFilter = 'all';
        }

        $baseScope = User::query()->where('role', UserRole::Researcher->value);

        $counts = [
            'total' => (clone $baseScope)->count(),
            'active' => (clone $baseScope)->where('is_active', true)->count(),
            'inactive' => (clone $baseScope)->where('is_active', false)->count(),
        ];

        $query = (clone $baseScope)->with([
            'researcher' => static fn ($q) => $q
                ->with(['college', 'department', 'program'])
                ->withCount('protocols'),
        ]);

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
            $query->where(function ($q) use ($like): void {
                $q->where('first_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhereHas('researcher', function ($rq) use ($like): void {
                        $rq->where('college_name', 'like', $like)
                            ->orWhere('department_name', 'like', $like)
                            ->orWhere('program_name', 'like', $like)
                            ->orWhereHas('college', static fn ($cq) => $cq->where('name', 'like', $like));
                    });
            });
        }

        $researchers = $query
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(20)
            ->withQueryString();

        return view('secretariat.directory', [
            'researchers' => $researchers,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'counts' => $counts,
            'colleges' => College::orderBy('name')->get(),
            'departments' => Department::orderBy('name')->get(),
            'programs' => Program::orderBy('name')->get(),
        ]);
    }

    public function update(UpdateResearcherRequest $request, User $user): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage', $user);
        abort_unless($user->isResearcher(), 403, 'Secretariat may only manage researcher accounts.');

        $validated = $request->validated();

        DB::transaction(static function () use ($user, $validated): void {
            $user->forceFill([
                'first_name' => trim((string) $validated['first_name']),
                'middle_name' => isset($validated['middle_name']) ? (trim((string) $validated['middle_name']) ?: null) : null,
                'last_name' => trim((string) $validated['last_name']),
                'email' => strtolower(trim((string) $validated['email'])),
            ])->save();

            $profileFields = array_filter([
                'affiliation_type' => $validated['affiliation_type'] ?? ($user->researcher?->affiliation_type ?? 'internal'),
                'college_id' => $validated['college_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'program_id' => $validated['program_id'] ?? null,
                'college_name' => isset($validated['college_name']) ? (trim((string) $validated['college_name']) ?: null) : null,
                'department_name' => isset($validated['department_name']) ? (trim((string) $validated['department_name']) ?: null) : null,
                'program_name' => isset($validated['program_name']) ? (trim((string) $validated['program_name']) ?: null) : null,
                'contact_number' => isset($validated['contact_number']) ? (trim((string) $validated['contact_number']) ?: null) : null,
            ], static fn ($val, $key) => array_key_exists($key, $validated), ARRAY_FILTER_USE_BOTH);

            if (! empty($profileFields)) {
                $user->researcher()->updateOrCreate(
                    ['user_id' => $user->id],
                    $profileFields
                );
            }
        });

        $message = "Researcher account for {$user->fresh()->full_name} updated.";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }

    public function toggleStatus(Request $request, User $user): JsonResponse|RedirectResponse
    {
        Gate::authorize('toggleStatus', $user);
        abort_unless($user->isResearcher(), 403, 'Secretariat may only manage researcher accounts.');

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        $state = $user->is_active ? 'activated' : 'deactivated';
        $message = "Researcher account {$user->full_name} has been {$state}.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'is_active' => $user->is_active,
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroy(Request $request, User $user): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $user);
        abort_unless($user->isResearcher(), 403, 'Secretariat may only manage researcher accounts.');

        $name = $user->full_name;
        DB::transaction(static function () use ($user): void {
            $user->forceFill(['is_active' => false])->save();
            $user->delete();
        });

        $message = "Researcher account {$name} has been archived.";

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return back()->with('success', $message);
    }
}
