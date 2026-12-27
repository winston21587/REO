<?php

namespace App\Http\Controllers\Secretariat;

use App\Http\Controllers\Controller;
use App\Models\OfficeSchedule;
use App\Models\ProtocolAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(): View
    {
        $schedules = OfficeSchedule::query()
            ->ordered()
            ->get();

        $activeSchedules = $schedules
            ->where('is_active', true)
            ->values();

        $stats = [
            'active' => $activeSchedules->count(),
            'submission' => $activeSchedules->where('activity_type', OfficeSchedule::TYPE_SUBMISSION)->count(),
            'revision' => $activeSchedules->where('activity_type', OfficeSchedule::TYPE_REVISION)->count(),
            'inactive' => $schedules->where('is_active', false)->count(),
        ];

        return view('secretariat.schedule', [
            'schedules' => $schedules,
            'activeSchedules' => $activeSchedules,
            'activityTypes' => OfficeSchedule::ACTIVITY_TYPES,
            'stats' => $stats,
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'day_range' => ['required', 'string', 'max:120'],
            'activity_title' => ['required', 'string', 'max:160'],
            'activity_type' => ['required', 'string', 'in:submission,revision,claiming,other'],
            'time_window' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $actor = $request->user();

        $schedule = DB::transaction(function () use ($request, $validated, $actor): OfficeSchedule {
            $nextSort = array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                ? (int) $validated['sort_order']
                : ((int) OfficeSchedule::query()->max('sort_order') + 1);

            $created = OfficeSchedule::create([
                'day_range' => trim((string) $validated['day_range']),
                'activity_title' => trim((string) $validated['activity_title']),
                'activity_type' => (string) $validated['activity_type'],
                'time_window' => trim((string) $validated['time_window']),
                'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                    ? trim((string) $validated['notes'])
                    : null,
                'sort_order' => $nextSort,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'office_schedule_created',
                'description' => sprintf(
                    'Added office schedule "%s" (%s, %s).',
                    $created->activity_title,
                    $created->day_range,
                    $created->time_window
                ),
                'metadata' => [
                    'schedule_id' => $created->id,
                    'activity_type' => $created->activity_type,
                    'is_active' => $created->is_active,
                ],
                'ip_address' => $request->ip(),
            ]);

            DB::afterCommit(static function (): void {
                OfficeSchedule::forgetActiveCache();
            });

            return $created;
        });

        OfficeSchedule::forgetActiveCache();

        $message = "Schedule window \"{$schedule->activity_title}\" ({$schedule->day_range}) added.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'schedule' => $schedule,
            ], 201);
        }

        return redirect()
            ->route('secretariat.schedule.index')
            ->with('success', $message);
    }

    public function update(Request $request, OfficeSchedule $schedule): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'day_range' => ['required', 'string', 'max:120'],
            'activity_title' => ['required', 'string', 'max:160'],
            'activity_type' => ['required', 'string', 'in:submission,revision,claiming,other'],
            'time_window' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $actor = $request->user();

        DB::transaction(function () use ($request, $validated, $actor, $schedule): void {
            $schedule->update([
                'day_range' => trim((string) $validated['day_range']),
                'activity_title' => trim((string) $validated['activity_title']),
                'activity_type' => (string) $validated['activity_type'],
                'time_window' => trim((string) $validated['time_window']),
                'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== ''
                    ? trim((string) $validated['notes'])
                    : null,
                'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null
                    ? (int) $validated['sort_order']
                    : $schedule->sort_order,
                'is_active' => $request->has('is_active')
                    ? $request->boolean('is_active')
                    : $schedule->is_active,
            ]);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'office_schedule_updated',
                'description' => sprintf(
                    'Updated office schedule "%s" (%s, %s).',
                    $schedule->activity_title,
                    $schedule->day_range,
                    $schedule->time_window
                ),
                'metadata' => [
                    'schedule_id' => $schedule->id,
                    'activity_type' => $schedule->activity_type,
                    'is_active' => $schedule->is_active,
                ],
                'ip_address' => $request->ip(),
            ]);

            DB::afterCommit(static function (): void {
                OfficeSchedule::forgetActiveCache();
            });
        });

        OfficeSchedule::forgetActiveCache();

        $message = "Schedule window \"{$schedule->activity_title}\" updated.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
                'schedule' => $schedule->fresh(),
            ]);
        }

        return redirect()
            ->route('secretariat.schedule.index')
            ->with('success', $message);
    }

    public function destroy(Request $request, OfficeSchedule $schedule): JsonResponse|RedirectResponse
    {
        $actor = $request->user();
        $title = $schedule->activity_title;
        $dayRange = $schedule->day_range;

        DB::transaction(function () use ($request, $actor, $schedule, $title, $dayRange): void {
            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'office_schedule_deleted',
                'description' => sprintf('Deleted office schedule "%s" (%s).', $title, $dayRange),
                'metadata' => [
                    'schedule_id' => $schedule->id,
                    'activity_type' => $schedule->activity_type,
                ],
                'ip_address' => $request->ip(),
            ]);

            $schedule->delete();

            DB::afterCommit(static function (): void {
                OfficeSchedule::forgetActiveCache();
            });
        });

        OfficeSchedule::forgetActiveCache();

        $message = "Schedule window \"{$title}\" removed.";

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ]);
        }

        return redirect()
            ->route('secretariat.schedule.index')
            ->with('success', $message);
    }
}
