<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateAccountPasswordRequest;
use App\Http\Requests\Auth\UpdateAccountSettingsRequest;
use App\Models\College;
use App\Models\Department;
use App\Models\Program;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AccountSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user()->load([
            'researcher.college',
            'researcher.department',
            'researcher.program',
            'reviewer',
            'committeeMember',
        ]);

        $colleges = collect();
        $academicStructure = [];

        if ($user->isResearcher()) {
            $colleges = College::query()
                ->where('is_active', true)
                ->with([
                    'departments' => fn ($q) => $q->where('is_active', true)
                        ->orderBy('name')
                        ->with([
                            'programs' => fn ($p) => $p->where('is_active', true)->orderBy('name'),
                        ]),
                ])
                ->orderBy('name')
                ->get();

            $academicStructure = $colleges->map(static fn (College $college): array => [
                'id' => $college->id,
                'name' => $college->name,
                'code' => $college->code,
                'departments' => $college->departments->map(static fn (Department $dept): array => [
                    'id' => $dept->id,
                    'name' => $dept->name,
                    'code' => $dept->code,
                    'programs' => $dept->programs->map(static fn (Program $prog): array => [
                        'id' => $prog->id,
                        'name' => $prog->name,
                        'code' => $prog->code,
                    ])->values()->all(),
                ])->values()->all(),
            ])->values()->all();
        }

        $rawPrefs = is_array($user->email_preferences) ? $user->email_preferences : [];
        $emailPreferences = [
            'enabled' => (bool) ($rawPrefs['enabled'] ?? true),
            'workflow_updates' => (bool) ($rawPrefs['workflow_updates'] ?? true),
            'appointments' => (bool) ($rawPrefs['appointments'] ?? true),
            'meetings' => (bool) ($rawPrefs['meetings'] ?? true),
        ];

        return view('account.settings', [
            'user' => $user,
            'researcher' => $user->researcher,
            'reviewer' => $user->reviewer,
            'committeeMember' => $user->committeeMember,
            'colleges' => $colleges,
            'academicStructure' => $academicStructure,
            'emailPreferences' => $emailPreferences,
        ]);
    }

    public function update(UpdateAccountSettingsRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        DB::transaction(function () use ($user, $data, $request): void {
            $prefsInput = $request->input('email_preferences');
            $existingPrefs = is_array($user->email_preferences) ? $user->email_preferences : [];

            $mergedPrefs = $existingPrefs;
            if ($request->has('email_preferences') || $request->has('update_email_preferences')) {
                $mergedPrefs = [
                    'enabled' => filter_var($prefsInput['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'workflow_updates' => filter_var($prefsInput['workflow_updates'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'appointments' => filter_var($prefsInput['appointments'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'meetings' => filter_var($prefsInput['meetings'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ];
            }

            $user->forceFill([
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'email_preferences' => $mergedPrefs,
            ])->save();

            if ($user->isResearcher() && $user->researcher) {
                $affiliation = $data['affiliation_type'] ?? $user->researcher->affiliation_type;
                $isExternal = $affiliation === 'external';

                $college = (! $isExternal && ! empty($data['college_id']))
                    ? College::find((int) $data['college_id'])
                    : null;
                $department = (! $isExternal && ! empty($data['department_id']))
                    ? Department::find((int) $data['department_id'])
                    : null;
                $program = (! $isExternal && ! empty($data['program_id']))
                    ? Program::find((int) $data['program_id'])
                    : null;

                $user->researcher->forceFill([
                    'affiliation_type' => $affiliation,
                    'college_id' => $isExternal ? null : ($college?->id ?? $user->researcher->college_id),
                    'department_id' => $isExternal ? null : ($department?->id ?? $user->researcher->department_id),
                    'program_id' => $isExternal ? null : ($program?->id ?? $user->researcher->program_id),
                    'college_name' => $isExternal
                        ? ($data['college_name'] ?? $data['institution'] ?? $user->researcher->college_name)
                        : ($college?->name ?? $data['college_name'] ?? $user->researcher->college_name),
                    'department_name' => $isExternal
                        ? ($data['department_name'] ?? null)
                        : ($department?->name ?? $data['department_name'] ?? $user->researcher->department_name),
                    'program_name' => $isExternal
                        ? ($data['program_name'] ?? null)
                        : ($program?->name ?? $data['program_name'] ?? $user->researcher->program_name),
                    'contact_number' => $data['contact_number'] ?? $user->researcher->contact_number,
                ])->save();
            }

            if ($user->isReviewer() && $user->reviewer) {
                $reviewerUpdates = [];
                if (array_key_exists('expertise', $data)) {
                    $reviewerUpdates['expertise'] = $data['expertise'];
                }
                if (array_key_exists('affiliation', $data)) {
                    $reviewerUpdates['affiliation'] = $data['affiliation'];
                }
                if ($request->has('is_available')) {
                    $reviewerUpdates['is_available'] = $request->boolean('is_available');
                }
                if (! empty($reviewerUpdates)) {
                    $user->reviewer->forceFill($reviewerUpdates)->save();
                }
            }

            if (($user->isSecretariat() || $user->isChair() || $user->isSuperAdmin()) && $user->committeeMember) {
                $memberUpdates = [];
                if (array_key_exists('title', $data)) {
                    $memberUpdates['title'] = $data['title'];
                }
                if (array_key_exists('position_label', $data)) {
                    $memberUpdates['position_label'] = $data['position_label'];
                }
                if (! empty($memberUpdates)) {
                    $user->committeeMember->forceFill($memberUpdates)->save();
                }
            }
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Account settings saved successfully.',
            ]);
        }

        return redirect()
            ->route('account.settings')
            ->with('success', 'Account settings saved successfully.');
    }

    public function updatePassword(UpdateAccountPasswordRequest $request): RedirectResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'require_password_change' => false,
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Password updated successfully.',
            ]);
        }

        return redirect()
            ->route('account.settings')
            ->with('success', 'Your password has been updated successfully.');
    }
}
