<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Mail\OtpVerificationMail;
use App\Models\College;
use App\Models\Department;
use App\Models\Program;
use App\Models\Researcher;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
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

        return view('auth.register', [
            'colleges' => $colleges,
            'academicStructure' => $academicStructure,
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $ttlMinutes = (int) config('reo.auth.otp_ttl_minutes', 10);
        $otp = (string) random_int(100000, 999999);

        $isExternal = $data['affiliation_type'] === 'external';

        $college = (! $isExternal && ! empty($data['college_id']))
            ? College::find((int) $data['college_id'])
            : null;
        $department = (! $isExternal && ! empty($data['department_id']))
            ? Department::find((int) $data['department_id'])
            : null;
        $program = (! $isExternal && ! empty($data['program_id']))
            ? Program::find((int) $data['program_id'])
            : null;

        /** @var User $user */
        $user = DB::transaction(function () use ($data, $otp, $ttlMinutes, $isExternal, $college, $department, $program): User {
            $newUser = User::create([
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => UserRole::Researcher,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => null,
                'otp_code_hash' => Hash::make($otp),
                'otp_expires_at' => now()->addMinutes($ttlMinutes),
                'email_preferences' => [
                    'enabled' => true,
                    'workflow_updates' => true,
                    'appointments' => true,
                    'meetings' => true,
                ],
            ]);

            Researcher::create([
                'user_id' => $newUser->id,
                'affiliation_type' => $data['affiliation_type'],
                'college_id' => $college?->id,
                'department_id' => $department?->id,
                'program_id' => $program?->id,
                'college_name' => $isExternal
                    ? ($data['college_name'] ?? $data['institution'] ?? null)
                    : ($college?->name ?? $data['college_name'] ?? null),
                'department_name' => $isExternal
                    ? ($data['department_name'] ?? null)
                    : ($department?->name ?? $data['department_name'] ?? null),
                'program_name' => $isExternal
                    ? ($data['program_name'] ?? null)
                    : ($program?->name ?? $data['program_name'] ?? null),
                'contact_number' => $data['contact_number'] ?? null,
            ]);

            return $newUser;
        });

        $request->session()->put('otp_pending_email', $user->email);

        try {
            Mail::to($user->email)->send(new OtpVerificationMail(
                user: $user,
                otpCode: $otp,
                purpose: 'verify_email',
                ttlMinutes: $ttlMinutes,
            ));

            return redirect()
                ->route('otp.show', ['email' => $user->email])
                ->with('success', "Account created! Enter the 6-digit verification code sent to {$user->email}.");
        } catch (\Throwable $e) {
            Log::warning('Registration OTP email delivery failed', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('otp.show', ['email' => $user->email])
                ->with('warning', 'Your account was created, but we could not deliver the verification email right now. Please click "Resend Code" in a moment or contact the REO Secretariat.');
        }
    }
}
