<?php

namespace Tests\Feature;

use App\Enums\ProtocolStatus;
use App\Enums\UserRole;
use App\Mail\OtpVerificationMail;
use App\Models\College;
use App\Models\Department;
use App\Models\Program;
use App\Models\Protocol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Concerns\CreatesReoFixtures;
use Tests\TestCase;

class AuthAndSecurityTest extends TestCase
{
    use CreatesReoFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPrivateStorage();
        $this->seedCoreLookupData();
    }

    public function test_session_regenerates_before_redirect_on_require_password_change_and_role_login(): void
    {
        // 1. Account with require_password_change = true must regenerate session ID BEFORE redirecting to /change-password
        $tempUser = $this->createUserWithRole(UserRole::Admin, [
            'email' => 'temp.admin@reo.wmsu.edu.ph',
            'require_password_change' => true,
            'plain_password' => 'TempPass123!',
        ]);

        $this->get(route('login'))->assertOk();
        $preLoginSessionId = session()->getId();

        $response = $this->post(route('login.store'), [
            'email' => $tempUser->email,
            'password' => 'TempPass123!',
        ]);

        $response->assertRedirect(route('password.change'));
        $this->assertAuthenticatedAs($tempUser);
        $this->assertNotSame($preLoginSessionId, session()->getId(), 'Session ID must regenerate before require_password_change redirect.');

        // Log out cleanly before testing standard role logins
        $this->post(route('logout'))->assertRedirect(route('login'));

        // 2. Every role regenerates session ID on login and routes to its proper portal
        $roleDestinations = [
            [UserRole::Researcher, route('researcher.dashboard')],
            [UserRole::Reviewer, route('reviewer.dashboard')],
            [UserRole::Admin, route('secretariat.intake')],
            [UserRole::Chair, route('chair.desk')],
            [UserRole::SuperAdmin, route('super_admin.accounts')],
        ];

        foreach ($roleDestinations as [$role, $expectedDestination]) {
            $user = $this->createUserWithRole($role, [
                'plain_password' => 'Password123!',
            ]);

            $this->get(route('login'))->assertOk();
            $beforeId = session()->getId();

            $loginRes = $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'Password123!',
            ]);

            $loginRes->assertRedirect($expectedDestination);
            $this->assertAuthenticatedAs($user);
            $this->assertNotSame($beforeId, session()->getId(), "Session ID did not regenerate on {$role->value} login.");

            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
        }
    }

    public function test_logout_requires_post_and_rejects_get_with_405(): void
    {
        $user = $this->createUserWithRole(UserRole::Researcher);

        $this->actingAs($user)
            ->get('/logout')
            ->assertStatus(405);

        $this->assertAuthenticatedAs($user);

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_researcher_registration_allows_duplicate_names_hashes_otp_and_enforces_10_minute_expiry(): void
    {
        Mail::fake();

        $college = College::where('is_active', true)->firstOrFail();
        $dept = Department::where('college_id', $college->id)->where('is_active', true)->first();
        $program = $dept ? Program::where('department_id', $dept->id)->where('is_active', true)->first() : null;

        $basePayload = [
            'first_name' => 'Maria',
            'middle_name' => 'Santos',
            'last_name' => 'Reyes',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
            'affiliation_type' => 'internal',
            'college_id' => $college->id,
            'department_id' => $dept?->id,
            'program_id' => $program?->id,
            'contact_number' => '09170001111',
        ];

        $capturedOtps = [];
        Mail::assertNothingSent();

        // Register first researcher
        $res1 = $this->post(route('register.store'), array_merge($basePayload, [
            'email' => 'maria.reyes.one@wmsu.edu.ph',
        ]));
        $res1->assertRedirect(route('otp.show', ['email' => 'maria.reyes.one@wmsu.edu.ph']));

        // Register second researcher with IDENTICAL first_name + last_name (no legacy duplicate-name lockout!)
        $res2 = $this->post(route('register.store'), array_merge($basePayload, [
            'email' => 'maria.reyes.two@wmsu.edu.ph',
        ]));
        $res2->assertRedirect(route('otp.show', ['email' => 'maria.reyes.two@wmsu.edu.ph']));

        Mail::assertSent(OtpVerificationMail::class, function (OtpVerificationMail $mail) use (&$capturedOtps): bool {
            $capturedOtps[$mail->user->email] = $mail->otpCode;

            return true;
        });

        $this->assertCount(2, $capturedOtps);

        $user1 = User::where('email', 'maria.reyes.one@wmsu.edu.ph')->firstOrFail();
        $user2 = User::where('email', 'maria.reyes.two@wmsu.edu.ph')->firstOrFail();

        // OTP must be cryptographically hashed (never stored plaintext) with ~10 min expiry
        $this->assertNotSame($capturedOtps[$user1->email], $user1->otp_code_hash);
        $this->assertTrue(Hash::check($capturedOtps[$user1->email], $user1->otp_code_hash));
        $this->assertNotNull($user1->otp_expires_at);
        $this->assertTrue($user1->otp_expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));

        // Expired OTP (past 10 minutes) MUST be rejected!
        $user1->forceFill(['otp_expires_at' => now()->subMinute()])->save();

        $expiredRes = $this->post(route('otp.verify'), [
            'email' => $user1->email,
            'otp' => $capturedOtps[$user1->email],
        ]);
        $expiredRes->assertSessionHasErrors('otp');
        $this->assertNull($user1->fresh()->email_verified_at);

        // Valid non-expired OTP for user2 MUST succeed and clear hash
        $validRes = $this->post(route('otp.verify'), [
            'email' => $user2->email,
            'otp' => $capturedOtps[$user2->email],
        ]);
        $validRes->assertRedirect(route('login'));

        $user2->refresh();
        $this->assertNotNull($user2->email_verified_at);
        $this->assertNull($user2->otp_code_hash);
        $this->assertNull($user2->otp_expires_at);
    }

    public function test_ensure_password_changed_blocks_protected_portal_routes_until_password_updated(): void
    {
        $user = $this->createUserWithRole(UserRole::Chair, [
            'email' => 'forced.chair@reo.wmsu.edu.ph',
            'require_password_change' => true,
            'plain_password' => 'TempChair123!',
        ]);

        // Blocked on web protected routes -> redirected to password.change
        $this->actingAs($user)
            ->get(route('chair.desk'))
            ->assertRedirect(route('password.change'));

        $this->actingAs($user)
            ->get(route('account.settings'))
            ->assertRedirect(route('password.change'));

        // Blocked on JSON protected endpoints -> 403
        $this->actingAs($user)
            ->getJson(route('notifications.index'))
            ->assertStatus(403)
            ->assertJson(['require_password_change' => true]);

        // Password change page itself IS accessible
        $this->actingAs($user)
            ->get(route('password.change'))
            ->assertOk();

        // Update password via POST /change-password
        $changeRes = $this->actingAs($user)->post(route('password.change.store'), [
            'password' => 'PermanentStrong99!',
            'password_confirmation' => 'PermanentStrong99!',
        ]);
        $changeRes->assertRedirect(route('chair.desk'));

        $user->refresh();
        $this->assertFalse($user->require_password_change);
        $this->assertTrue(Hash::check('PermanentStrong99!', $user->password));

        // Now protected portal route succeeds
        $this->actingAs($user)
            ->get(route('chair.desk'))
            ->assertOk();
    }

    public function test_committee_ai_endpoints_enforce_authentication_and_committee_roles(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $reviewer = $this->createUserWithRole(UserRole::Reviewer);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);

        $category = $this->defaultCategory();
        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Qualitative',
            'study_title' => 'AI Security Guard Verification Study',
            'status' => ProtocolStatus::AwaitingClassification,
        ]);

        // Unauthenticated web -> 302 redirect to login; JSON -> 401
        $this->post(route('committee.ai.review_type', $protocol))->assertRedirect(route('login'));
        $this->post(route('committee.ai.suggest_reviewers', $protocol))->assertRedirect(route('login'));
        $this->postJson(route('committee.ai.review_type', $protocol))->assertStatus(401);
        $this->postJson(route('committee.ai.suggest_reviewers', $protocol))->assertStatus(401);

        // Researcher & Reviewer -> 403 Forbidden
        $this->actingAs($researcher)->postJson(route('committee.ai.review_type', $protocol))->assertStatus(403);
        $this->actingAs($researcher)->postJson(route('committee.ai.suggest_reviewers', $protocol))->assertStatus(403);
        $this->actingAs($reviewer)->postJson(route('committee.ai.review_type', $protocol))->assertStatus(403);
        $this->actingAs($reviewer)->postJson(route('committee.ai.suggest_reviewers', $protocol))->assertStatus(403);

        // Force rule-based fallback (zero external HTTP calls in test) and verify admin + chair get 200 JSON
        config([
            'services.ai.openrouter.api_key' => null,
            'services.ai.groq.api_key' => null,
        ]);

        $this->actingAs($secretariat)
            ->postJson(route('committee.ai.review_type', $protocol))
            ->assertOk()
            ->assertJsonStructure(['suggested_review_type', 'review_type', 'label', 'confidence', 'reasoning', 'source']);

        $this->actingAs($chair)
            ->postJson(route('committee.ai.suggest_reviewers', $protocol))
            ->assertOk()
            ->assertJsonStructure(['recommended', 'suggestions', 'source']);
    }

    public function test_static_security_hygiene_checks(): void
    {
        // 1. Exposed credential / text leak file must be deleted
        $this->assertFileDoesNotExist(
            public_path('images/winston21587-reo-8a5edab282632443.txt'),
            'Exposed text file public/images/winston21587-reo-8a5edab282632443.txt must remain deleted.'
        );

        // 2. Zero cdn.tailwindcss.com references anywhere in resources/views/
        $viewIterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views'))
        );
        foreach ($viewIterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $contents = (string) file_get_contents($file->getPathname());
            $this->assertStringNotContainsString(
                'cdn.tailwindcss.com',
                $contents,
                "Found forbidden Tailwind Play CDN in {$file->getPathname()}"
            );
        }

        // 3. Zero public/uploads/ or public_uploads references in config/filesystems.php
        $filesystemsConfig = (string) file_get_contents(config_path('filesystems.php'));
        $this->assertStringNotContainsString('public/uploads', $filesystemsConfig);
        $this->assertStringNotContainsString('public_uploads', $filesystemsConfig);

        // 4. Zero raw env() calls and zero production dd() calls anywhere in app/ (tokenized, ignoring comments)
        $appIterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path())
        );
        foreach ($appIterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $contents = (string) file_get_contents($file->getPathname());
            $tokens = token_get_all($contents);
            $count = count($tokens);

            for ($i = 0; $i < $count; $i++) {
                $token = $tokens[$i];
                if (! is_array($token) || $token[0] !== T_STRING) {
                    continue;
                }

                $fn = strtolower($token[1]);
                if ($fn !== 'env' && $fn !== 'dd') {
                    continue;
                }

                // Skip method/static calls (->env(), ::env()) or function declarations
                $prev = null;
                for ($p = $i - 1; $p >= 0; $p--) {
                    if (is_array($tokens[$p]) && in_array($tokens[$p][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $prev = $tokens[$p];
                    break;
                }
                if (is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                    continue;
                }

                // Check next non-whitespace token is '('
                $next = null;
                for ($n = $i + 1; $n < $count; $n++) {
                    if (is_array($tokens[$n]) && in_array($tokens[$n][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $next = $tokens[$n];
                    break;
                }

                if ($next === '(') {
                    $this->fail("Found forbidden {$fn}() call in {$file->getPathname()} on line {$token[2]}");
                }
            }
        }

        // 5. Security headers present on web responses
        $res = $this->get(route('home'));
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options');
        $res->assertHeader('Referrer-Policy');
    }

    public function test_reo_rebrand_visual_hygiene_landing_info_and_mobile_apk_plan(): void
    {
        // 1. Zero border-l- classes across resources/views/ and resources/css/app.css
        $appCss = (string) file_get_contents(resource_path('css/app.css'));
        $this->assertStringNotContainsString(
            'border-l-',
            $appCss,
            'Found forbidden border-l- class in resources/css/app.css'
        );

        // 2. Zero border-l- classes AND zero visible REOC / Research Ethics Oversight Committee across resources/views/
        $viewIterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path('views'))
        );
        foreach ($viewIterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());

            $this->assertStringNotContainsString(
                'border-l-',
                $contents,
                "Found forbidden border-l- class in {$file->getPathname()}"
            );

            $sanitized = str_replace(['reoc_code', 'cert-reoc-code', 'reoc-nobg.png'], '', $contents);
            $this->assertStringNotContainsString(
                'REOC',
                $sanitized,
                "Found legacy visible REOC reference in {$file->getPathname()}"
            );
            $this->assertStringNotContainsStringIgnoringCase(
                'Research Ethics Oversight Committee',
                $sanitized,
                "Found legacy 'Research Ethics Oversight Committee' in {$file->getPathname()}"
            );
        }

        // 3. GET / renders HTTP 200 with authentic Research Ethics Office institutional info
        $home = $this->get(route('home'));
        $home->assertOk();
        $home->assertSee('Research Ethics Office');
        $home->assertSee('reo@wmsu.edu.ph');
        $home->assertSee('Research Center Building');
        $home->assertDontSee('Research Ethics Oversight Committee');

        // 4. Custom 404 error page renders cleanly for guests without RouteNotFoundException or legacy REOC copy
        config(['app.debug' => false]);
        $notFound = $this->get('/non-existent-reo-verification-path');
        $notFound->assertNotFound();
        $notFound->assertSee('Research Ethics Office');
        $notFound->assertDontSee('Research Ethics Oversight Committee');

        // 5. MOBILE_APK_PLAN.md exists and has zero REOC references
        $apkPlanPath = base_path('MOBILE_APK_PLAN.md');
        $this->assertFileExists($apkPlanPath);
        $apkPlanContents = (string) file_get_contents($apkPlanPath);
        $this->assertStringNotContainsStringIgnoringCase(
            'REOC',
            $apkPlanContents,
            'Found legacy REOC reference in MOBILE_APK_PLAN.md'
        );
        $this->assertStringNotContainsStringIgnoringCase(
            'Research Ethics Oversight Committee',
            $apkPlanContents,
            'Found legacy Research Ethics Oversight Committee reference in MOBILE_APK_PLAN.md'
        );
    }
}
