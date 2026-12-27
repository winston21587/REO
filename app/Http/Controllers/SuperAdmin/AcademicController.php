<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreCollegeRequest;
use App\Http\Requests\SuperAdmin\StoreDepartmentRequest;
use App\Http\Requests\SuperAdmin\StoreProgramRequest;
use App\Http\Requests\SuperAdmin\UpdateCollegeRequest;
use App\Http\Requests\SuperAdmin\UpdateDepartmentRequest;
use App\Http\Requests\SuperAdmin\UpdateProgramRequest;
use App\Models\College;
use App\Models\Department;
use App\Models\Program;
use App\Models\ProtocolAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AcademicController extends Controller
{
    public function index(): View
    {
        $colleges = College::query()
            ->with([
                'departments' => fn ($q) => $q
                    ->withCount('programs')
                    ->orderBy('name')
                    ->with(['programs' => fn ($p) => $p->orderBy('name')]),
            ])
            ->withCount(['departments', 'researchers'])
            ->orderBy('name')
            ->get();

        $departments = Department::query()
            ->with('college:id,name,code')
            ->orderBy('name')
            ->get();

        $stats = [
            'colleges' => $colleges->count(),
            'active_colleges' => $colleges->where('is_active', true)->count(),
            'departments' => $departments->count(),
            'programs' => Program::query()->count(),
        ];

        return view('super_admin.academics', [
            'colleges' => $colleges,
            'departments' => $departments,
            'stats' => $stats,
        ]);
    }

    public function storeCollege(StoreCollegeRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $college = DB::transaction(function () use ($request, $validated, $actor): College {
            $created = College::create([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'color_assign' => $validated['color_assign'] ?? '#8B0000',
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_college_created',
                'description' => sprintf('Created college "%s" (%s).', $created->name, $created->code),
                'metadata' => ['college_id' => $created->id, 'code' => $created->code],
                'ip_address' => $request->ip(),
            ]);

            return $created;
        });

        $message = "College \"{$college->name}\" created successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'college' => $college], 201);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function updateCollege(UpdateCollegeRequest $request, College $college): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($request, $validated, $actor, $college): void {
            $college->update([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'color_assign' => array_key_exists('color_assign', $validated)
                    ? ($validated['color_assign'] ?? $college->color_assign)
                    : $college->color_assign,
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $college->is_active,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_college_updated',
                'description' => sprintf('Updated college "%s" (%s).', $college->name, $college->code),
                'metadata' => ['college_id' => $college->id, 'code' => $college->code, 'is_active' => $college->is_active],
                'ip_address' => $request->ip(),
            ]);
        });

        $message = "College \"{$college->name}\" updated successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'college' => $college->fresh()]);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function destroyCollege(Request $request, College $college): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $name = $college->name;

        DB::transaction(function () use ($request, $actor, $college): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_college_deleted',
                'description' => sprintf('Deleted college "%s" (%s).', $college->name, $college->code),
                'metadata' => [
                    'college_id' => $college->id,
                    'code' => $college->code,
                    'departments_count' => $college->departments()->count(),
                ],
                'ip_address' => $request->ip(),
            ]);

            $college->delete();
        });

        $message = "College \"{$name}\" deleted successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function storeDepartment(StoreDepartmentRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $department = DB::transaction(function () use ($request, $validated, $actor): Department {
            $created = Department::create([
                'college_id' => (int) $validated['college_id'],
                'name' => $validated['name'],
                'code' => $validated['code'],
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_department_created',
                'description' => sprintf('Created department "%s" (%s).', $created->name, $created->code),
                'metadata' => [
                    'department_id' => $created->id,
                    'college_id' => $created->college_id,
                    'code' => $created->code,
                ],
                'ip_address' => $request->ip(),
            ]);

            return $created;
        });

        $message = "Department \"{$department->name}\" created successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'department' => $department], 201);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function updateDepartment(UpdateDepartmentRequest $request, Department $department): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($request, $validated, $actor, $department): void {
            $department->update([
                'college_id' => (int) $validated['college_id'],
                'name' => $validated['name'],
                'code' => $validated['code'],
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $department->is_active,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_department_updated',
                'description' => sprintf('Updated department "%s" (%s).', $department->name, $department->code),
                'metadata' => [
                    'department_id' => $department->id,
                    'college_id' => $department->college_id,
                    'is_active' => $department->is_active,
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        $message = "Department \"{$department->name}\" updated successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'department' => $department->fresh()]);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $name = $department->name;

        DB::transaction(function () use ($request, $actor, $department): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_department_deleted',
                'description' => sprintf('Deleted department "%s" (%s).', $department->name, $department->code),
                'metadata' => [
                    'department_id' => $department->id,
                    'college_id' => $department->college_id,
                    'programs_count' => $department->programs()->count(),
                ],
                'ip_address' => $request->ip(),
            ]);

            $department->delete();
        });

        $message = "Department \"{$name}\" deleted successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function storeProgram(StoreProgramRequest $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $program = DB::transaction(function () use ($request, $validated, $actor): Program {
            $created = Program::create([
                'department_id' => (int) $validated['department_id'],
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_program_created',
                'description' => sprintf('Created program "%s".', $created->name),
                'metadata' => [
                    'program_id' => $created->id,
                    'department_id' => $created->department_id,
                    'code' => $created->code,
                ],
                'ip_address' => $request->ip(),
            ]);

            return $created;
        });

        $message = "Program \"{$program->name}\" created successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'program' => $program], 201);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function updateProgram(UpdateProgramRequest $request, Program $program): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        DB::transaction(function () use ($request, $validated, $actor, $program): void {
            $program->update([
                'department_id' => (int) $validated['department_id'],
                'name' => $validated['name'],
                'code' => array_key_exists('code', $validated) ? $validated['code'] : $program->code,
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $program->is_active,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_program_updated',
                'description' => sprintf('Updated program "%s".', $program->name),
                'metadata' => [
                    'program_id' => $program->id,
                    'department_id' => $program->department_id,
                    'is_active' => $program->is_active,
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        $message = "Program \"{$program->name}\" updated successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'program' => $program->fresh()]);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }

    public function destroyProgram(Request $request, Program $program): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        $name = $program->name;

        DB::transaction(function () use ($request, $actor, $program): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'academic_program_deleted',
                'description' => sprintf('Deleted program "%s".', $program->name),
                'metadata' => [
                    'program_id' => $program->id,
                    'department_id' => $program->department_id,
                ],
                'ip_address' => $request->ip(),
            ]);

            $program->delete();
        });

        $message = "Program \"{$name}\" deleted successfully.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('super_admin.academics.index')->with('success', $message);
    }
}
