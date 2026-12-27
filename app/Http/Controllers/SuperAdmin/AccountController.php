<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreAccountRequest;
use App\Http\Requests\SuperAdmin\UpdateAccountRequest;
use App\Mail\AccountProvisionedMail;
use App\Models\CommitteeMember;
use App\Models\ProtocolAuditLog;
use App\Models\Reviewer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function redirectToAccounts(): RedirectResponse
    {
        return redirect()->route('super_admin.accounts.index');
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $allowedRoles = array_merge(['all'], UserRole::values());
        $roleFilter = strtolower(trim((string) $request->query('role', 'all')));
        if (! in_array($roleFilter, $allowedRoles, true)) {
            $roleFilter = 'all';
        }

        $statusFilter = strtolower(trim((string) $request->query('status', 'all')));
        if (! in_array($statusFilter, ['all', 'active', 'inactive'], true)) {
            $statusFilter = 'all';
        }

        $search = trim((string) $request->query('search', ''));

        $query = User::query()
            ->with([
                'committeeMember',
                'reviewer',
                'researcher.college',
                'researcher.department',
                'researcher.program',
            ])
            ->withCount('reviewerAssignments');

        if ($roleFilter !== 'all') {
            $query->where('role', $roleFilter);
        }

        if ($statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($sub) use ($like): void {
                $sub->where('first_name', 'like', $like)
                    ->orWhere('middle_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        $users = $query->latest('id')->paginate(20)->withQueryString();

        $byRole = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->groupBy('role')
            ->pluck('total', 'role');

        $byActive = User::query()
            ->selectRaw('is_active, COUNT(*) as total')
            ->groupBy('is_active')
            ->pluck('total', 'is_active');

        $roleCounts = [
            'all' => (int) $byRole->sum(),
            'super_admin' => (int) ($byRole[UserRole::SuperAdmin->value] ?? 0),
            'admin' => (int) ($byRole[UserRole::Admin->value] ?? 0),
            'chair' => (int) ($byRole[UserRole::Chair->value] ?? 0),
            'reviewer' => (int) ($byRole[UserRole::Reviewer->value] ?? 0),
            'researcher' => (int) ($byRole[UserRole::Researcher->value] ?? 0),
            'active' => (int) ($byActive[1] ?? $byActive[true] ?? 0),
            'inactive' => (int) ($byActive[0] ?? $byActive[false] ?? 0),
        ];

        $globalBlindReviewEnabled = ! Reviewer::query()->where('show_researcher_identity', true)->exists();

        return view('super_admin.accounts', [
            'users' => $users,
            'roleFilter' => $roleFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'roleCounts' => $roleCounts,
            'roles' => UserRole::cases(),
            'provisionableRoles' => [
                UserRole::Admin,
                UserRole::Chair,
                UserRole::Reviewer,
                UserRole::SuperAdmin,
            ],
            'globalBlindReviewEnabled' => $globalBlindReviewEnabled,
        ]);
    }

    public function store(StoreAccountRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('provisionStaff', User::class);

        $actor = $request->user();
        $validated = $request->validated();
        $role = UserRole::from($validated['role']);
        $temporaryPassword = self::generateTemporaryPassword();

        $user = DB::transaction(function () use ($request, $actor, $validated, $role, $temporaryPassword): User {
            $created = User::create([
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'password' => Hash::make($temporaryPassword),
                'role' => $role,
                'is_active' => true,
                'require_password_change' => true,
                'email_verified_at' => now(),
            ]);

            if ($role === UserRole::Reviewer) {
                Reviewer::create([
                    'user_id' => $created->id,
                    'expertise' => $validated['expertise'] ?? null,
                    'affiliation' => $validated['affiliation'] ?? null,
                    'show_researcher_identity' => $request->boolean('show_researcher_identity', false),
                    'is_available' => $request->boolean('is_available', true),
                ]);
            } elseif ($role->isStaff()) {
                CommitteeMember::create([
                    'user_id' => $created->id,
                    'title' => $validated['title'] ?? null,
                    'position_label' => $validated['position_label'] ?? $role->label(),
                ]);
            }

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'account_provisioned',
                'from_status' => null,
                'to_status' => $role->value,
                'description' => sprintf(
                    'Provisioned %s account for %s (%s).',
                    $role->label(),
                    $created->full_name,
                    $created->email
                ),
                'metadata' => [
                    'target_user_id' => $created->id,
                    'target_email' => $created->email,
                    'target_role' => $role->value,
                ],
                'ip_address' => $request->ip(),
            ]);

            return $created;
        });

        $emailSent = $this->sendProvisionedEmail($user, $temporaryPassword, 'provision');

        $message = $emailSent
            ? "{$role->label()} account created for {$user->full_name}. Temporary credentials were emailed to {$user->email}."
            : "{$role->label()} account created for {$user->full_name}, but the credential email could not be delivered. Use Reset Password once mail settings are verified.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'email_sent' => $emailSent,
                'user' => $user->load(['committeeMember', 'reviewer']),
            ], 201);
        }

        return redirect()
            ->route('super_admin.accounts.index')
            ->with($emailSent ? 'success' : 'warning', $message);
    }

    public function update(UpdateAccountRequest $request, User $user): RedirectResponse|JsonResponse
    {
        $actor = $request->user();
        Gate::authorize('updateProfile', $user);

        $validated = $request->validated();
        $newRole = UserRole::from($validated['role']);
        $oldRole = $user->role instanceof UserRole ? $user->role : UserRole::from((string) $user->role);

        if ($actor && $user->id === $actor->id) {
            if ($newRole !== UserRole::SuperAdmin) {
                return $this->errorResponse($request, 'You cannot demote your own Super Administrator account.');
            }

            if ($request->has('is_active') && ! $request->boolean('is_active')) {
                return $this->errorResponse($request, 'You cannot deactivate your own account.');
            }
        }

        $nextActive = ($actor && $user->id === $actor->id)
            ? true
            : ($request->has('is_active') ? $request->boolean('is_active') : $user->is_active);

        $blockedMessage = DB::transaction(function () use ($request, $actor, $user, $validated, $oldRole, $newRole, $nextActive): ?string {
            if ($oldRole === UserRole::SuperAdmin && ($newRole !== UserRole::SuperAdmin || ! $nextActive)) {
                $otherActiveSuperAdmins = User::query()
                    ->where('role', UserRole::SuperAdmin->value)
                    ->where('is_active', true)
                    ->where('id', '!=', $user->id)
                    ->lockForUpdate()
                    ->count();

                if ($otherActiveSuperAdmins === 0) {
                    return 'Cannot demote or deactivate the last active Super Administrator.';
                }
            }

            $user->update([
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'role' => $newRole,
                'is_active' => $nextActive,
            ]);

            if ($newRole === UserRole::Reviewer) {
                $existingReviewer = $user->reviewer;
                Reviewer::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'expertise' => $validated['expertise'] ?? $existingReviewer?->expertise,
                        'affiliation' => $validated['affiliation'] ?? $existingReviewer?->affiliation,
                        'show_researcher_identity' => $request->has('show_researcher_identity')
                            ? $request->boolean('show_researcher_identity')
                            : ($existingReviewer?->show_researcher_identity ?? false),
                        'is_available' => $request->has('is_available')
                            ? $request->boolean('is_available')
                            : ($existingReviewer?->is_available ?? true),
                    ]
                );
            } elseif ($newRole->isStaff()) {
                $existingMember = $user->committeeMember;
                CommitteeMember::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'title' => array_key_exists('title', $validated) ? $validated['title'] : $existingMember?->title,
                        'position_label' => array_key_exists('position_label', $validated)
                            ? ($validated['position_label'] ?? $newRole->label())
                            : ($existingMember?->position_label ?? $newRole->label()),
                    ]
                );
            } elseif ($newRole === UserRole::Researcher && $user->researcher) {
                $user->researcher->update([
                    'contact_number' => array_key_exists('contact_number', $validated)
                        ? $validated['contact_number']
                        : $user->researcher->contact_number,
                    'affiliation_type' => $validated['affiliation_type'] ?? $user->researcher->affiliation_type,
                ]);
            }

            if ($actor && $user->id !== $actor->id && (! $nextActive || $oldRole !== $newRole)) {
                $this->invalidateUserSessions($user->id);
            }

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'account_updated',
                'from_status' => $oldRole->value,
                'to_status' => $newRole->value,
                'description' => sprintf(
                    'Updated account for %s (%s).',
                    $user->full_name,
                    $user->email
                ),
                'metadata' => [
                    'target_user_id' => $user->id,
                    'old_role' => $oldRole->value,
                    'new_role' => $newRole->value,
                    'is_active' => $nextActive,
                ],
                'ip_address' => $request->ip(),
            ]);

            return null;
        });

        if ($blockedMessage !== null) {
            return $this->errorResponse($request, $blockedMessage);
        }

        $message = "Account for {$user->full_name} updated successfully.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'user' => $user->fresh(['committeeMember', 'reviewer', 'researcher']),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse|JsonResponse
    {
        $actor = $request->user();

        if ($actor && $user->id === $actor->id) {
            return $this->errorResponse($request, 'You cannot deactivate your own account.');
        }

        Gate::authorize('toggleStatus', $user);

        $blockedMessage = DB::transaction(function () use ($request, $actor, $user): ?string {
            if ($user->isSuperAdmin() && $user->is_active) {
                $otherActiveSuperAdmins = User::query()
                    ->where('role', UserRole::SuperAdmin->value)
                    ->where('is_active', true)
                    ->where('id', '!=', $user->id)
                    ->lockForUpdate()
                    ->count();

                if ($otherActiveSuperAdmins === 0) {
                    return 'Cannot deactivate the last active Super Administrator.';
                }
            }

            $wasActive = $user->is_active;
            $user->is_active = ! $wasActive;
            $user->save();

            if (! $user->is_active) {
                $this->invalidateUserSessions($user->id);
            }

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => $user->is_active ? 'account_activated' : 'account_deactivated',
                'from_status' => $wasActive ? 'active' : 'inactive',
                'to_status' => $user->is_active ? 'active' : 'inactive',
                'description' => sprintf(
                    '%s account for %s (%s).',
                    $user->is_active ? 'Activated' : 'Deactivated',
                    $user->full_name,
                    $user->email
                ),
                'metadata' => [
                    'target_user_id' => $user->id,
                    'target_role' => $user->role instanceof UserRole ? $user->role->value : (string) $user->role,
                ],
                'ip_address' => $request->ip(),
            ]);

            return null;
        });

        if ($blockedMessage !== null) {
            return $this->errorResponse($request, $blockedMessage);
        }

        $message = $user->is_active
            ? "Account for {$user->full_name} has been activated."
            : "Account for {$user->full_name} has been deactivated.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'is_active' => $user->is_active,
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function resetPassword(Request $request, User $user): RedirectResponse|JsonResponse
    {
        $actor = $request->user();

        if ($actor && $user->id === $actor->id) {
            return $this->errorResponse($request, 'Please change your own password from Account Settings.');
        }

        Gate::authorize('manage', $user);

        $temporaryPassword = self::generateTemporaryPassword();

        DB::transaction(function () use ($request, $actor, $user, $temporaryPassword): void {
            $user->update([
                'password' => Hash::make($temporaryPassword),
                'require_password_change' => true,
            ]);

            $this->invalidateUserSessions($user->id);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'account_password_reset',
                'from_status' => null,
                'to_status' => 'require_password_change',
                'description' => sprintf(
                    'Reset password and enforced first-login change for %s (%s).',
                    $user->full_name,
                    $user->email
                ),
                'metadata' => [
                    'target_user_id' => $user->id,
                    'target_role' => $user->role instanceof UserRole ? $user->role->value : (string) $user->role,
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        $emailSent = $this->sendProvisionedEmail($user, $temporaryPassword, 'reset');

        $message = $emailSent
            ? "Temporary password generated for {$user->full_name} and emailed to {$user->email}."
            : "Temporary password generated for {$user->full_name}, but email delivery failed. Check mail configuration and try again.";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'email_sent' => $emailSent,
            ]);
        }

        return redirect()->back()->with($emailSent ? 'success' : 'warning', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse|JsonResponse
    {
        $actor = $request->user();

        if ($actor && $user->id === $actor->id) {
            return $this->errorResponse($request, 'You cannot delete your own account.');
        }

        Gate::authorize('delete', $user);

        $targetName = $user->full_name;

        $blockedMessage = DB::transaction(function () use ($request, $actor, $user): ?string {
            if ($user->isSuperAdmin()) {
                $otherActiveSuperAdmins = User::query()
                    ->where('role', UserRole::SuperAdmin->value)
                    ->where('is_active', true)
                    ->where('id', '!=', $user->id)
                    ->lockForUpdate()
                    ->count();

                if ($otherActiveSuperAdmins === 0) {
                    return 'Cannot delete the last active Super Administrator.';
                }
            }

            $user->update(['is_active' => false]);
            $this->invalidateUserSessions($user->id);

            ProtocolAuditLog::create([
                'protocol_id' => null,
                'user_id' => $actor?->id,
                'action' => 'account_deleted',
                'from_status' => $user->role instanceof UserRole ? $user->role->value : (string) $user->role,
                'to_status' => 'soft_deleted',
                'description' => sprintf(
                    'Soft-deleted account for %s (%s).',
                    $user->full_name,
                    $user->email
                ),
                'metadata' => [
                    'target_user_id' => $user->id,
                    'target_email' => $user->email,
                    'target_role' => $user->role instanceof UserRole ? $user->role->value : (string) $user->role,
                ],
                'ip_address' => $request->ip(),
            ]);

            $user->delete();

            return null;
        });

        if ($blockedMessage !== null) {
            return $this->errorResponse($request, $blockedMessage);
        }

        $message = "Account for {$targetName} has been archived.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->back()->with('success', $message);
    }

    private function sendProvisionedEmail(User $user, string $temporaryPassword, string $context): bool
    {
        try {
            Mail::to($user->email)->send(new AccountProvisionedMail($user, $temporaryPassword));

            return true;
        } catch (\Throwable $e) {
            Log::warning('Failed to deliver AccountProvisionedMail', [
                'context' => $context,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function invalidateUserSessions(int $userId): void
    {
        try {
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to invalidate user sessions after governance update', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function errorResponse(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return redirect()->back()->with('error', $message);
    }

    /**
     * Generate a 14-character CSPRNG temporary password guaranteed to contain
     * uppercase, lowercase, digit, and symbol characters using random_int().
     */
    private static function generateTemporaryPassword(int $length = 14): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%&*+-=?';
        $all = $upper . $lower . $digits . $symbols;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        for ($i = count($chars); $i < $length; $i++) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        // Cryptographic Fisher-Yates shuffle
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
