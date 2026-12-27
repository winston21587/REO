<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\College;
use App\Models\CommitteeMember;
use App\Models\Department;
use App\Models\Program;
use App\Models\Researcher;
use App\Models\Reviewer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DefaultUsersSeeder extends Seeder
{
    public function run(): void
    {
        $defaultPassword = Hash::make('Password123!');
        $verifiedAt = now();

        // 1. Super Admin (System Governance)
        $superAdmin = User::updateOrCreate(
            ['email' => 'superadmin@reo.wmsu.edu.ph'],
            [
                'first_name' => 'REO',
                'middle_name' => null,
                'last_name' => 'SuperAdmin',
                'password' => $defaultPassword,
                'role' => UserRole::SuperAdmin,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => $verifiedAt,
                'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            ]
        );
        CommitteeMember::updateOrCreate(
            ['user_id' => $superAdmin->id],
            [
                'title' => null,
                'position_label' => 'System Administrator, WMSU REO',
            ]
        );

        // 2. Secretariat Admin (Intake, Hardcopy, OR/CV, Reviewer Dispatch, Meetings)
        $secretariat = User::updateOrCreate(
            ['email' => 'secretariat@reo.wmsu.edu.ph'],
            [
                'first_name' => 'Marissa',
                'middle_name' => 'D.',
                'last_name' => 'Villanueva',
                'password' => $defaultPassword,
                'role' => UserRole::Admin,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => $verifiedAt,
                'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            ]
        );
        CommitteeMember::updateOrCreate(
            ['user_id' => $secretariat->id],
            [
                'title' => 'Ms.',
                'position_label' => 'REO Secretariat Officer',
            ]
        );

        // 3. Committee Chair (Classification, Final Ethical Verdicts, Signatory)
        $chair = User::updateOrCreate(
            ['email' => 'chair@reo.wmsu.edu.ph'],
            [
                'first_name' => 'Elena',
                'middle_name' => 'M.',
                'last_name' => 'Santos',
                'password' => $defaultPassword,
                'role' => UserRole::Chair,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => $verifiedAt,
                'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            ]
        );
        CommitteeMember::updateOrCreate(
            ['user_id' => $chair->id],
            [
                'title' => 'Dr.',
                'position_label' => 'Chair, Research Ethics Office',
            ]
        );

        // 4. Primary Ethics Reviewers (2 distinct expertise domains; Blind Evaluation ON by default)
        $reviewerOne = User::updateOrCreate(
            ['email' => 'reviewer1@reo.wmsu.edu.ph'],
            [
                'first_name' => 'Roberto',
                'middle_name' => 'C.',
                'last_name' => 'Reyes',
                'password' => $defaultPassword,
                'role' => UserRole::Reviewer,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => $verifiedAt,
                'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            ]
        );
        Reviewer::updateOrCreate(
            ['user_id' => $reviewerOne->id],
            [
                'expertise' => 'Clinical Research, Nursing, Public Health, Biomedical Ethics, Vulnerable Populations',
                'affiliation' => 'WMSU College of Nursing',
                'show_researcher_identity' => false,
                'is_available' => true,
            ]
        );

        $reviewerTwo = User::updateOrCreate(
            ['email' => 'reviewer2@reo.wmsu.edu.ph'],
            [
                'first_name' => 'Clarissa',
                'middle_name' => 'A.',
                'last_name' => 'Mendoza',
                'password' => $defaultPassword,
                'role' => UserRole::Reviewer,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => $verifiedAt,
                'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            ]
        );
        Reviewer::updateOrCreate(
            ['user_id' => $reviewerTwo->id],
            [
                'expertise' => 'Social Sciences, Psychology, Education, Computing Studies, Data Privacy, Qualitative Methods',
                'affiliation' => 'WMSU College of Liberal Arts',
                'show_researcher_identity' => false,
                'is_available' => true,
            ]
        );

        // 5. Demo Internal Researcher
        $ccs = College::where('code', 'CCS')->first();
        $dcs = $ccs ? Department::where('college_id', $ccs->id)->where('code', 'DCS')->first() : null;
        $bscs = $dcs ? Program::where('department_id', $dcs->id)->first() : null;

        $researcherUser = User::updateOrCreate(
            ['email' => 'researcher@reo.wmsu.edu.ph'],
            [
                'first_name' => 'Juan',
                'middle_name' => 'L.',
                'last_name' => 'Dela Cruz',
                'password' => $defaultPassword,
                'role' => UserRole::Researcher,
                'is_active' => true,
                'require_password_change' => false,
                'email_verified_at' => $verifiedAt,
                'email_preferences' => ['enabled' => true, 'workflow_updates' => true],
            ]
        );
        Researcher::updateOrCreate(
            ['user_id' => $researcherUser->id],
            [
                'affiliation_type' => 'internal',
                'college_id' => $ccs?->id,
                'department_id' => $dcs?->id,
                'program_id' => $bscs?->id,
                'college_name' => $ccs?->name ?? 'College of Computing Studies',
                'department_name' => $dcs?->name ?? 'Department of Computer Science',
                'program_name' => $bscs?->name ?? 'Bachelor of Science in Computer Science',
                'contact_number' => '09171234567',
            ]
        );
    }
}
