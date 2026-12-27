<?php

namespace Tests\Feature;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Enums\RevisionStatus;
use App\Enums\UserRole;
use App\Models\CmsContent;
use App\Models\DocumentRequirement;
use App\Models\ErrorReport;
use App\Models\Meeting;
use App\Models\MeetingAgendaItem;
use App\Models\MeetingAttendee;
use App\Models\OfficeSchedule;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\ProtocolFeedback;
use App\Models\ProtocolReviewerAssignment;
use App\Models\ProtocolRevision;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReoFixtures;
use Tests\TestCase;
use ZipArchive;

class PortalRenderAndExportsTest extends TestCase
{
    use CreatesReoFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPrivateStorage();
        $this->seedCoreLookupData();
    }

    public function test_all_primary_views_across_all_5_roles_and_public_auth_render_200_and_exports_succeed(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $reviewer = $this->createUserWithRole(UserRole::Reviewer);
        $superAdmin = $this->createUserWithRole(UserRole::SuperAdmin);

        $category = $this->defaultCategory();

        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9901',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Mixed Methods',
            'study_title' => 'Institutional Full Render & Export Verification Protocol',
            'status' => ProtocolStatus::UnderReview,
            'review_type' => ReviewType::FullBoard,
            'or_number' => 'OR-2026-7777',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
        ]);

        $revision = ProtocolRevision::create([
            'protocol_id' => $protocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::UnderReview,
            'submitted_at' => now(),
        ]);

        $req = DocumentRequirement::where('slug', 'research-protocol')->firstOrFail();
        $pdfBytes = $this->makeValidPdfBytes(0, 'Render Check PDF');
        Storage::disk('private')->put("protocols/{$protocol->id}/render.pdf", $pdfBytes);

        ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $req->id,
            'slot_label_snapshot' => $req->name,
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/render.pdf",
            'original_filename' => 'render_protocol.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcher->id,
            'is_visible_to_researcher' => true,
        ]);

        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewer->id,
            'revision_round' => 0,
            'assigned_by' => $secretariat->id,
            'blind_slot_number' => 1,
            'status' => 'assigned',
        ]);

        $meeting = Meeting::create([
            'title' => 'Monthly REO Full Board Meeting',
            'type' => 'Regular',
            'meeting_date' => now()->addDays(7),
            'venue' => 'WMSU REO Conference Hall',
            'status' => 'Scheduled',
            'agenda_status' => 'Final',
            'created_by' => $secretariat->id,
        ]);
        MeetingAgendaItem::create([
            'meeting_id' => $meeting->id,
            'protocol_id' => $protocol->id,
            'section' => 'Full Board Protocols',
            'content' => 'Deliberation of assigned study protocol.',
            'sort_order' => 1,
        ]);
        foreach ([
            [$chair, 'chair'],
            [$reviewer, 'reviewer'],
        ] as [$attendee, $attendeeRole]) {
            MeetingAttendee::create([
                'meeting_id' => $meeting->id,
                'user_id' => $attendee->id,
                'role' => $attendeeRole,
                'status' => 'Invited',
            ]);
        }

        // 1. Public Routes
        $this->get(route('home'))->assertOk();
        $this->get(route('legal.terms'))->assertOk();
        $this->get(route('legal.privacy'))->assertOk();
        $this->get(route('public.mobile_app'))->assertOk();

        // 2. Guest Auth Routes
        $this->get(route('login'))->assertOk();
        $this->get(route('register'))->assertOk();
        $this->get(route('password.request'))->assertOk();
        $this->get(route('otp.show'))->assertOk();

        // 3. Researcher Portal
        $this->actingAs($researcher)->get(route('researcher.dashboard'))->assertOk();
        $this->actingAs($researcher)->get(route('researcher.protocols.create'))->assertOk();
        $this->actingAs($researcher)->get(route('researcher.protocols.show', $protocol))->assertOk();

        // 4. Secretariat Portal + CSV & DOCX Exports
        $this->actingAs($secretariat)->get(route('secretariat.intake'))->assertOk();
        $this->actingAs($secretariat)->get(route('secretariat.pipeline'))->assertOk();
        $this->actingAs($secretariat)->get(route('secretariat.protocols.show', $protocol))->assertOk();
        $this->actingAs($secretariat)->get(route('secretariat.meetings.index'))->assertOk();
        $this->actingAs($secretariat)->get(route('secretariat.analytics'))->assertOk();
        $this->actingAs($secretariat)->get(route('secretariat.directory.index'))->assertOk();
        $this->actingAs($secretariat)->get(route('secretariat.schedule.index'))->assertOk();

        // CSV Export verification
        $csvRes = $this->actingAs($secretariat)->get(route('secretariat.analytics.csv'));
        $csvRes->assertOk();
        $csvBody = $csvRes->streamedContent();
        $this->assertStringContainsString('Protocol Code', $csvBody);
        $this->assertStringContainsString('WMSU-REO-2026-9901', $csvBody);
        $this->assertStringContainsString($meeting->meeting_date->format('Y-m-d'), $csvBody);

        // DOCX Export verification: real .docx ZIP binary containing word/document.xml (ZERO dd()!)
        $docxRes = $this->actingAs($secretariat)->get(route('secretariat.analytics.docx'));
        $docxRes->assertOk();
        $docxFile = $docxRes->getFile();
        $this->assertNotNull($docxFile);
        $docxPath = $docxFile->getPathname();
        $this->assertFileExists($docxPath);
        $docxBytes = (string) file_get_contents($docxPath);
        $this->assertStringStartsWith("PK\x03\x04", $docxBytes, 'Analytics DOCX export must be a valid ZIP/.docx binary.');

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($docxPath) === true, 'DOCX export must open cleanly as a ZIP archive.');
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertStringContainsString('WMSU-REO-2026-9901', $xml);
        $this->assertStringContainsString($meeting->meeting_date->format('m-d-y'), $xml);
        @unlink($docxPath);

        // 5. Committee Chair Portal
        $this->actingAs($chair)->get(route('chair.desk'))->assertOk();
        $this->actingAs($chair)->get(route('chair.protocols.show', $protocol))->assertOk();
        $this->actingAs($chair)->get(route('chair.meetings.index'))->assertOk();

        // 6. Reviewer Portal
        $this->actingAs($reviewer)->get(route('reviewer.dashboard'))->assertOk();
        $this->actingAs($reviewer)->get(route('reviewer.protocols.show', $protocol))->assertOk();
        $this->actingAs($reviewer)->get(route('reviewer.meetings.index'))->assertOk();

        // 7. Super Admin Portal
        $this->actingAs($superAdmin)->get(route('super_admin.accounts.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('super_admin.fees.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('super_admin.requirements.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('super_admin.academics.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('super_admin.cms.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('super_admin.audit_logs.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('super_admin.error_reports.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('secretariat.schedule.index'))->assertOk();

        // 8. Shared Account Settings, Notifications, Change Password & Role Dashboard Redirects across ALL 5 roles
        $dashboardTargets = [
            [$researcher, route('researcher.dashboard')],
            [$secretariat, route('secretariat.intake')],
            [$chair, route('chair.desk')],
            [$reviewer, route('reviewer.dashboard')],
            [$superAdmin, route('super_admin.accounts')],
        ];
        foreach ($dashboardTargets as [$actor, $expectedDashboard]) {
            $this->actingAs($actor)->get(route('dashboard'))->assertRedirect($expectedDashboard);
            $this->actingAs($actor)->get(route('account.settings'))->assertOk();
            $this->actingAs($actor)->get(route('notifications.index'))->assertOk();
            $this->actingAs($actor)->get(route('password.change'))->assertOk();
        }
    }

    public function test_ux_fixes_notifications_pagination_workflow_svg_ledger_reviewer_picker_and_document_viewer_regressions(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $reviewer = $this->createUserWithRole(UserRole::Reviewer);

        $category = $this->defaultCategory();

        // 1. Seed 25 UserNotification rows and assert GET /notifications paginates cleanly (HTTP 200 + ?page=2)
        for ($i = 1; $i <= 25; $i++) {
            UserNotification::forceCreate([
                'user_id' => $researcher->id,
                'title' => "Protocol Status Update #{$i}",
                'message' => "Automated regression check notification #{$i}.",
                'type' => 'info',
                'is_read' => false,
                'created_at' => now()->subMinutes(25 - $i),
                'updated_at' => now()->subMinutes(25 - $i),
            ]);
        }

        $notifPage1 = $this->actingAs($researcher)->get(route('notifications.index'));
        $notifPage1->assertOk();
        $notifPage1->assertSee('?page=2', false);
        $notifPage1->assertSee('Protocol Status Update #25');

        $notifPage2 = $this->actingAs($researcher)->get(route('notifications.index', ['page' => 2]));
        $notifPage2->assertOk();
        $notifPage2->assertSee('Protocol Status Update #1');

        // 2. Assert GET / renders the custom inline SVG REO workflow flowchart
        $homeRes = $this->get(route('home'));
        $homeRes->assertOk();
        $homeRes->assertSee('id="workflow"', false);
        $homeRes->assertSee('<svg', false);
        $homeRes->assertSee('Online Submission');
        $homeRes->assertSee('Ethics Clearance Issued');

        // 3. Seed intake, pipeline/review, and chair protocols for table-fixed ledger & workspace checks
        $intakeProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9910',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Intake Ledger Table Fixed Verification Protocol',
            'status' => ProtocolStatus::PendingIntake,
            'review_type' => ReviewType::Unassigned,
            'or_number' => 'OR-2026-8810',
            'or_status' => OrStatus::Pending,
            'cv_status' => 'pending',
        ]);

        $reviewProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9911',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Mixed Methods',
            'study_title' => 'Reviewer Picker & Document Viewer Verification Protocol',
            'status' => ProtocolStatus::NeedsReviewer,
            'review_type' => ReviewType::Expedited,
            'or_number' => 'OR-2026-8811',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
        ]);

        $chairProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9912',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Qualitative',
            'study_title' => 'Chair Desk Table Fixed Verification Protocol',
            'status' => ProtocolStatus::AwaitingClassification,
            'review_type' => ReviewType::Unassigned,
            'or_number' => 'OR-2026-8812',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
        ]);

        // Assert GET /secretariat/intake uses table-fixed (zero reo-ledger-scroll), synchronous pre-paint
        // reo-sidebar-is-collapsed script, .reo-sidebar-label, and z-[80] confirm modal
        $intakeRes = $this->actingAs($secretariat)->get(route('secretariat.intake'));
        $intakeRes->assertOk();
        $intakeRes->assertSee($intakeProtocol->protocol_code);
        $intakeRes->assertSee('table-fixed');
        $intakeRes->assertDontSee('reo-ledger-scroll');
        $intakeRes->assertSee('reo-sidebar-is-collapsed');
        $intakeRes->assertSee('reo-sidebar-label');
        $intakeRes->assertSee('z-[80]', false);

        // Also confirm Pipeline and Chair Desk ledgers use table-fixed with zero reo-ledger-scroll
        $pipelineRes = $this->actingAs($secretariat)->get(route('secretariat.pipeline', ['tab' => 'needs_reviewer']));
        $pipelineRes->assertOk();
        $pipelineRes->assertSee($reviewProtocol->protocol_code);
        $pipelineRes->assertSee('table-fixed');
        $pipelineRes->assertDontSee('reo-ledger-scroll');

        $chairDeskRes = $this->actingAs($chair)->get(route('chair.desk'));
        $chairDeskRes->assertOk();
        $chairDeskRes->assertSee($chairProtocol->protocol_code);
        $chairDeskRes->assertSee('table-fixed');
        $chairDeskRes->assertDontSee('reo-ledger-scroll');

        // 4. Assert GET /secretariat/protocols/{id} renders the searchable Reviewer Picker & Document Viewer
        $secretariatWs = $this->actingAs($secretariat)->get(route('secretariat.protocols.show', $reviewProtocol));
        $secretariatWs->assertOk();
        $secretariatWs->assertSee('id="reviewer-picker-search"', false);
        $secretariatWs->assertSee('Search by name, expertise, or department...');
        $secretariatWs->assertSee('aria-label="Filter reviewers"', false);
        $secretariatWs->assertSee('id="reviewer-picker-sort"', false);
        $secretariatWs->assertSee('AI Suggest Reviewers');
        $secretariatWs->assertSee('Lowest Workload');

        // Document viewer PDF.js + DOCX containers rendered inside workspace
        $secretariatWs->assertSee('reoDocumentViewer', false);
        $secretariatWs->assertSee('x-ref="pdfPages"', false);
        $secretariatWs->assertSee('x-ref="docxContainer"', false);
        $secretariatWs->assertSee('reo-pdf-pages', false);
        $secretariatWs->assertSee('reo-docx-host', false);
        $secretariatWs->assertSee('Fit Width');

        // Reviewer workspace also embeds unified document viewer
        ProtocolReviewerAssignment::create([
            'protocol_id' => $reviewProtocol->id,
            'reviewer_id' => $reviewer->id,
            'revision_round' => 0,
            'assigned_by' => $secretariat->id,
            'blind_slot_number' => 1,
            'status' => 'assigned',
        ]);
        $reviewerWs = $this->actingAs($reviewer)->get(route('reviewer.protocols.show', $reviewProtocol));
        $reviewerWs->assertOk();
        $reviewerWs->assertSee('reoDocumentViewer', false);
        $reviewerWs->assertSee('x-ref="pdfPages"', false);
        $reviewerWs->assertSee('x-ref="docxContainer"', false);

        // 5. Assert public/build/manifest.json and plain .js PDF.js worker exist cleanly (zero .mjs worker assets)
        $manifestPath = public_path('build/manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertArrayHasKey('resources/css/app.css', $manifest);
        $this->assertArrayHasKey('resources/js/app.js', $manifest);
        $this->assertArrayHasKey('node_modules/pdfjs-dist/build/pdf.mjs', $manifest);
        $vendorDocxEntry = collect($manifest)->first(static fn ($entry): bool => is_array($entry)
            && ($entry['name'] ?? null) === 'vendor-docx'
            && ($entry['isDynamicEntry'] ?? false) === true);
        $this->assertIsArray($vendorDocxEntry, 'Manifest must emit a dynamic vendor-docx chunk for docx-preview + jszip.');
        $this->assertFileExists(public_path('build/' . $vendorDocxEntry['file']));
        $this->assertArrayNotHasKey('node_modules/pdfjs-dist/build/pdf.worker.min.mjs', $manifest);

        $workerPublicPath = public_path('vendor/pdfjs/pdf.worker.min.js');
        $this->assertFileExists($workerPublicPath);
        $this->assertGreaterThan(100_000, filesize($workerPublicPath));

        // Ensure zero .mjs asset files are emitted into public/build/assets and app bundle targets plain .js worker
        $this->assertSame([], glob(public_path('build/assets/*.mjs')) ?: []);
        $appBundleRelPath = $manifest['resources/js/app.js']['file'] ?? null;
        $this->assertIsString($appBundleRelPath);
        $appBundlePath = public_path('build/' . $appBundleRelPath);
        $this->assertFileExists($appBundlePath);
        $appBundleContent = (string) file_get_contents($appBundlePath);
        $this->assertStringContainsString('/vendor/pdfjs/pdf.worker.min.js', $appBundleContent);
        $this->assertStringNotContainsString('.mjs', $appBundleContent);
    }

    public function test_crash_report_submission_creates_reference_code_notifies_super_admin_and_enforces_console_rbac(): void
    {
        $superAdmin = $this->createUserWithRole(UserRole::SuperAdmin);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $researcher = $this->createUserWithRole(UserRole::Researcher);

        $crashToken = 'crash-token-2026-verify';
        Cache::put("reo.crash.{$crashToken}", [
            'http_status' => 500,
            'url' => 'http://reo.test/researcher/protocols?secret=redacted',
            'method' => 'GET',
            'route_name' => 'researcher.dashboard',
            'exception_class' => 'RuntimeException',
            'error_message' => 'Simulated server diagnostic exception.',
            'stack_trace' => '#0 Simulated trace frame',
            'captured_at' => now()->toIso8601String(),
        ], now()->addMinutes(20));

        $submitRes = $this->actingAs($researcher)->postJson(route('error_reports.store'), [
            'crash_token' => $crashToken,
            'http_status' => 500,
            'source' => 'error_page',
            'user_notes' => 'Clicked open workspace and hit unexpected 500 error.',
        ]);

        $submitRes->assertCreated();
        $submitRes->assertJsonPath('ok', true);

        $refCode = (string) $submitRes->json('reference_code');
        $this->assertMatchesRegularExpression('/^ERR-\d{4}-\d{4}$/', $refCode);

        // One-time crash snapshot token must be consumed immediately
        $this->assertNull(Cache::get("reo.crash.{$crashToken}"));

        $report = ErrorReport::where('reference_code', $refCode)->firstOrFail();
        $this->assertSame($researcher->id, $report->user_id);
        $this->assertSame('researcher', $report->user_role);
        $this->assertSame(ErrorReport::STATUS_OPEN, $report->status);
        $this->assertSame(500, $report->http_status);
        $this->assertSame('RuntimeException', $report->exception_class);

        // Every active super_admin must receive an in-app notification linked to the crash report
        $notif = UserNotification::where('user_id', $superAdmin->id)
            ->latest('id')
            ->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString($refCode, $notif->title . ' ' . $notif->message);
        $this->assertStringContainsString('/super-admin/error-reports', (string) $notif->action_url);
        $this->assertStringContainsString("report={$report->id}", (string) $notif->action_url);

        // Super Admin console renders 200 (including deep-link ?report={id})
        $consoleRes = $this->actingAs($superAdmin)->get(route('super_admin.error_reports.index', ['report' => $report->id]));
        $consoleRes->assertOk();
        $consoleRes->assertSee($refCode);
        $consoleRes->assertSee('Simulated server diagnostic exception.');

        // Secretariat (admin) and Researcher receive strict 403 on Super Admin Crash Reports console
        $this->actingAs($secretariat)->get(route('super_admin.error_reports.index'))->assertForbidden();
        $this->actingAs($researcher)->get(route('super_admin.error_reports.index'))->assertForbidden();

        // Super Admin can resolve and delete the crash report
        $this->actingAs($superAdmin)->patchJson(route('super_admin.error_reports.update', $report), [
            'status' => ErrorReport::STATUS_RESOLVED,
            'resolution_notes' => 'Root cause identified and patched.',
        ])->assertOk();
        $this->assertSame(ErrorReport::STATUS_RESOLVED, $report->fresh()->status);

        $this->actingAs($superAdmin)->deleteJson(route('super_admin.error_reports.destroy', $report))
            ->assertOk();
        $this->assertDatabaseMissing('error_reports', ['id' => $report->id]);
    }

    public function test_weekly_office_schedule_crud_rbac_and_homepage_display(): void
    {
        $superAdmin = $this->createUserWithRole(UserRole::SuperAdmin);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $researcher = $this->createUserWithRole(UserRole::Researcher);

        // Seeded default schedule rows appear on GET /
        $this->assertSame(3, OfficeSchedule::count());

        $homeRes = $this->get(route('home'));
        $homeRes->assertOk();
        $homeRes->assertSee('Monday – Wednesday');
        $homeRes->assertSee('Application Submission');
        $homeRes->assertSee('Thursday – Friday');
        $homeRes->assertSee('Revision Submission');

        // RBAC: Secretariat (admin) and Super Admin get 200; Researcher gets 403
        $this->actingAs($secretariat)->get(route('secretariat.schedule.index'))->assertOk();
        $this->actingAs($superAdmin)->get(route('secretariat.schedule.index'))->assertOk();
        $this->actingAs($researcher)->get(route('secretariat.schedule.index'))->assertForbidden();
        $this->actingAs($researcher)->postJson(route('secretariat.schedule.store'), [
            'day_range' => 'Sunday',
            'activity_title' => 'Unauthorized Slot',
            'activity_type' => OfficeSchedule::TYPE_OTHER,
            'time_window' => '9:00 AM – 11:00 AM',
        ])->assertForbidden();

        // POST create (by Secretariat) -> invalidates cache and renders on GET /
        $createRes = $this->actingAs($secretariat)->postJson(route('secretariat.schedule.store'), [
            'day_range' => 'First Tuesday',
            'activity_title' => 'Full Board Ethics Orientation',
            'activity_type' => OfficeSchedule::TYPE_OTHER,
            'time_window' => '2:00 PM – 4:00 PM',
            'notes' => 'Monthly briefing for newly registered principal investigators.',
            'sort_order' => 4,
            'is_active' => true,
        ]);
        $createRes->assertCreated();
        $scheduleId = (int) $createRes->json('schedule.id');
        $schedule = OfficeSchedule::findOrFail($scheduleId);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('First Tuesday')
            ->assertSee('Full Board Ethics Orientation');

        // PATCH update (by Super Admin) -> reflects live on GET /
        $this->actingAs($superAdmin)->patchJson(route('secretariat.schedule.update', $schedule), [
            'day_range' => 'Second Tuesday',
            'activity_title' => 'Ethics Orientation & Q&A',
            'activity_type' => OfficeSchedule::TYPE_OTHER,
            'time_window' => '1:30 PM – 3:30 PM',
            'notes' => 'Updated monthly researcher orientation.',
            'sort_order' => 4,
            'is_active' => true,
        ])->assertOk();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Second Tuesday')
            ->assertSee('Ethics Orientation & Q&A')
            ->assertDontSee('Full Board Ethics Orientation');

        // DELETE remove (by Secretariat) -> disappears from GET /
        $this->actingAs($secretariat)->deleteJson(route('secretariat.schedule.destroy', $schedule))
            ->assertOk();
        $this->assertDatabaseMissing('office_schedules', ['id' => $schedule->id]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Ethics Orientation & Q&A');
    }

    public function test_secretariat_recommendation_letter_transitions_to_waiting_for_revision_and_attaches_researcher_visible_pdf(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $reviewer = $this->createUserWithRole(UserRole::Reviewer);
        $category = $this->defaultCategory();

        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9950',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Secretariat Pre-Revision Recommendation Letter Protocol (Niño & Peña)',
            'status' => ProtocolStatus::UnderReview,
            'review_type' => ReviewType::Expedited,
            'or_number' => 'OR-2026-9950',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
            'current_revision_round' => 0,
        ]);

        ProtocolRevision::create([
            'protocol_id' => $protocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::UnderReview,
            'submitted_at' => now(),
        ]);

        $assignment = ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewer->id,
            'revision_round' => 0,
            'assigned_by' => $secretariat->id,
            'blind_slot_number' => 1,
            'status' => 'assigned',
        ]);

        $letterPayload = [
            'title' => $protocol->study_title,
            'review_type' => 'Expedited Review',
            'num_sets' => '2 sets',
            'envelope_type' => 'Long Brown Envelope',
            'extra_notes' => 'Clarify participant confidentiality safeguards and informed consent withdrawal clause.',
            'ethics_review_1' => ['1', '4'],
            'ethics_review_2' => ['2', '6'],
            'recommended_actions' => ['1'],
            'deadline' => now()->addDays(14)->toDateString(),
        ];

        // Researcher cannot issue recommendation letters (403)
        $this->actingAs($researcher)->postJson(route('committee.protocols.recommendation_letter', $protocol), [
            'extra_notes' => 'Unauthorized attempt',
        ])->assertForbidden();

        // Secretariat AND Chair MUST receive 403 while protocol is still UnderReview (before reviewers finish)
        $this->actingAs($secretariat)
            ->postJson(route('committee.protocols.recommendation_letter', $protocol), $letterPayload)
            ->assertForbidden();
        $this->actingAs($chair)
            ->postJson(route('committee.protocols.recommendation_letter', $protocol), $letterPayload)
            ->assertForbidden();

        // Reviewer completes evaluation with Minor Modifications -> ReadyForChairDecision
        $assignment->forceFill([
            'status' => 'completed',
            'decision' => 'minor_modifications',
            'summary_remarks' => 'Clarify consent withdrawal procedures.',
            'completed_at' => now(),
        ])->save();
        $protocol->forceFill(['status' => ProtocolStatus::ReadyForChairDecision])->save();

        // Secretariat issues Recommendation Letter via shared /committee/protocols/{protocol}/recommendation-letter
        $res = $this->actingAs($secretariat)->postJson(route('committee.protocols.recommendation_letter', $protocol), $letterPayload);

        $res->assertCreated();
        $res->assertJsonPath('ok', true);
        $res->assertJsonPath('status', ProtocolStatus::WaitingForRevision->value);

        // Protocol transitions cleanly to waiting_for_revision
        $this->assertSame(ProtocolStatus::WaitingForRevision, $protocol->fresh()->status);

        // Attached PDF is persisted as researcher-visible RecommendationLetter with valid %PDF- bytes
        $docId = (int) $res->json('document.id');
        $recLetter = ProtocolDocument::findOrFail($docId);
        $this->assertSame(DocumentScope::RecommendationLetter, $recLetter->role_scope);
        $this->assertTrue($recLetter->is_visible_to_researcher);
        $this->assertTrue(Storage::disk('private')->exists($recLetter->storage_key));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($recLetter->storage_key));

        // Duplicate Recommendation Letter in the SAME round (Round 0) MUST be blocked with 422
        $this->actingAs($secretariat)
            ->postJson(route('committee.protocols.recommendation_letter', $protocol->fresh()), $letterPayload)
            ->assertStatus(422);
        $this->actingAs($chair)
            ->postJson(route('committee.protocols.recommendation_letter', $protocol->fresh()), $letterPayload)
            ->assertStatus(422);

        // ProtocolFeedback logged for researcher visibility
        $this->assertTrue(
            ProtocolFeedback::where('protocol_id', $protocol->id)
                ->where('category', 'recommendation_letter')
                ->where('is_visible_to_researcher', true)
                ->exists()
        );

        // Researcher CAN view and download the Recommendation Letter (200)
        $this->actingAs($researcher)->get(route('documents.serve', $recLetter))->assertOk();
        $this->actingAs($researcher)->get(route('documents.serve', ['document' => $recLetter, 'download' => 1]))->assertOk();

        // Secretariat receives 422 if ALL assigned reviewers unanimously recommended Approved
        $unanimousProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9951',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Unanimously Approved Reviewer Protocol',
            'status' => ProtocolStatus::ReadyForChairDecision,
            'review_type' => ReviewType::Expedited,
            'or_number' => 'OR-2026-9951',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
            'current_revision_round' => 0,
        ]);
        ProtocolRevision::create([
            'protocol_id' => $unanimousProtocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::Closed,
            'submitted_at' => now(),
        ]);
        ProtocolReviewerAssignment::create([
            'protocol_id' => $unanimousProtocol->id,
            'reviewer_id' => $reviewer->id,
            'revision_round' => 0,
            'assigned_by' => $secretariat->id,
            'blind_slot_number' => 1,
            'status' => 'completed',
            'decision' => 'approved',
            'summary_remarks' => 'Approved without changes.',
            'completed_at' => now(),
        ]);

        $this->actingAs($secretariat)
            ->postJson(route('committee.protocols.recommendation_letter', $unanimousProtocol), $letterPayload)
            ->assertStatus(422);
    }

    public function test_intake_or_cv_approval_gate_incomplete_or_update_stays_incomplete_and_chair_classify_locks_after_transition(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $category = $this->defaultCategory();

        // 1. Intake Approval requires BOTH Verified OR AND Verified CV (422 otherwise)
        $intakeProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9952',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Qualitative',
            'study_title' => 'Strict Intake OR & CV Gate Protocol',
            'status' => ProtocolStatus::PendingIntake,
            'review_type' => ReviewType::Unassigned,
            'or_number' => 'OR-2026-9952',
            'or_status' => OrStatus::Pending,
            'cv_status' => 'pending',
        ]);
        ProtocolRevision::create([
            'protocol_id' => $intakeProtocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::Submitted,
            'submitted_at' => now(),
        ]);

        // Neither verified -> 422
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.intake.approve', $intakeProtocol), [])
            ->assertStatus(422);

        // Only OR verified (CV still pending) -> 422
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.or.verify', $intakeProtocol), ['or_number' => 'OR-2026-9952'])
            ->assertOk();
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.intake.approve', $intakeProtocol->fresh()), [])
            ->assertStatus(422);

        // Only CV verified (OR pending) -> 422
        $intakeProtocol->refresh()->forceFill(['or_status' => OrStatus::Pending, 'cv_status' => 'valid'])->save();
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.intake.approve', $intakeProtocol->fresh()), [])
            ->assertStatus(422);

        // BOTH OR verified AND CV verified -> 200 -> AwaitingHardcopy
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.or.verify', $intakeProtocol->fresh()), ['or_number' => 'OR-2026-9952'])
            ->assertOk();
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.cv.verify', $intakeProtocol->fresh()), [])
            ->assertOk();
        $this->actingAs($secretariat)
            ->postJson(route('secretariat.intake.approve', $intakeProtocol->fresh()), [])
            ->assertOk();
        $this->assertSame(ProtocolStatus::AwaitingHardcopy, $intakeProtocol->fresh()->status);

        // 2. Saving OR during Incomplete MUST keep status = Incomplete until researcher clicks Resubmit Intake Corrections
        $incompleteProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9953',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Incomplete OR Save Stays Incomplete Protocol',
            'status' => ProtocolStatus::Incomplete,
            'review_type' => ReviewType::Unassigned,
            'or_number' => 'OR-BAD-001',
            'or_status' => OrStatus::Rejected,
            'or_rejection_remarks' => 'Receipt cropped.',
            'cv_status' => 'pending',
        ]);
        ProtocolRevision::create([
            'protocol_id' => $incompleteProtocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::Draft,
            'submitted_at' => now(),
        ]);

        $this->actingAs($researcher)
            ->postJson(route('researcher.protocols.or.store', $incompleteProtocol), [
                'or_number' => 'OR-FIXED-9953',
            ])
            ->assertOk();

        $incompleteProtocol->refresh();
        $this->assertSame(ProtocolStatus::Incomplete, $incompleteProtocol->status);
        $this->assertSame(OrStatus::Pending, $incompleteProtocol->or_status);
        $this->assertSame('OR-FIXED-9953', $incompleteProtocol->or_number);

        // Submitting Intake Corrections transitions Incomplete -> IncompleteResubmitted
        $this->actingAs($researcher)
            ->postJson(route('researcher.protocols.revisions.submit', $incompleteProtocol), [
                'researcher_notes' => 'Uploaded corrected OR and missing docs.',
            ])
            ->assertOk();
        $this->assertSame(ProtocolStatus::IncompleteResubmitted, $incompleteProtocol->fresh()->status);

        // 3. Chair classify() works ONLY in AwaitingClassification and returns 403 once protocol leaves AwaitingClassification
        $classifyProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9954',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Chair Classification Policy Lock Protocol',
            'status' => ProtocolStatus::AwaitingClassification,
            'review_type' => ReviewType::Unassigned,
            'or_number' => 'OR-2026-9954',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
        ]);

        $this->actingAs($chair)
            ->postJson(route('chair.protocols.classify', $classifyProtocol), [
                'review_type' => ReviewType::Expedited->value,
                'notes' => 'Minimal risk expedited study.',
            ])
            ->assertOk()
            ->assertJsonPath('status', ProtocolStatus::NeedsReviewer->value);

        $this->assertSame(ProtocolStatus::NeedsReviewer, $classifyProtocol->fresh()->status);

        // Attempting to classify again now that protocol is in NeedsReviewer MUST return 403
        $this->actingAs($chair)
            ->postJson(route('chair.protocols.classify', $classifyProtocol->fresh()), [
                'review_type' => ReviewType::FullBoard->value,
            ])
            ->assertForbidden();

        // Attempting to classify in ReadyForChairDecision MUST also return 403
        $classifyProtocol->forceFill(['status' => ProtocolStatus::ReadyForChairDecision])->save();
        $this->actingAs($chair)
            ->postJson(route('chair.protocols.classify', $classifyProtocol->fresh()), [
                'review_type' => ReviewType::Exempt->value,
            ])
            ->assertForbidden();
    }

    public function test_researcher_blocked_from_certificates_and_cover_letters_with_office_claiming_notice_while_chair_and_secretariat_access_succeeds(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $category = $this->defaultCategory();

        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-9960',
            'reoc_code' => '2026-REO-0099',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Approved Study With Physical Office Claiming Notice',
            'status' => ProtocolStatus::Approved,
            'review_type' => ReviewType::Exempt,
            'or_number' => 'OR-2026-9960',
            'or_status' => OrStatus::Verified,
            'cv_status' => 'valid',
            'approved_at' => now(),
            'expires_at' => now()->addYear(),
        ]);

        $revision = ProtocolRevision::create([
            'protocol_id' => $protocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::Closed,
            'submitted_at' => now()->subDays(5),
        ]);

        $certBytes = $this->makeValidPdfBytes(0, 'WMSU REO Clearance Certificate');
        $coverBytes = $this->makeValidPdfBytes(0, 'WMSU REO Cover Letter');

        Storage::disk('private')->put("protocols/{$protocol->id}/certificate.pdf", $certBytes);
        Storage::disk('private')->put("protocols/{$protocol->id}/cover_letter.pdf", $coverBytes);

        // Even if a legacy certification document has is_visible_to_researcher = true, policy MUST still return 403
        $certDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'slot_label_snapshot' => 'Ethics Clearance Certificate',
            'role_scope' => DocumentScope::ClearanceCertificate,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/certificate.pdf",
            'original_filename' => 'REO_Clearance_Certificate_2026-REO-0099.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($certBytes),
            'sha256' => hash('sha256', $certBytes),
            'uploaded_by' => $chair->id,
            'is_visible_to_researcher' => true,
        ]);

        $coverDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'slot_label_snapshot' => 'Official REO Cover Letter',
            'role_scope' => DocumentScope::CoverLetter,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/cover_letter.pdf",
            'original_filename' => 'REO_Cover_Letter_2026-REO-0099.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($coverBytes),
            'sha256' => hash('sha256', $coverBytes),
            'uploaded_by' => $chair->id,
            'is_visible_to_researcher' => false,
        ]);

        // Researcher receives 403 on BOTH inline and ?download=1 for Certificate & Cover Letter
        $this->actingAs($researcher)->get(route('documents.serve', $certDoc))->assertForbidden();
        $this->actingAs($researcher)->get(route('documents.serve', ['document' => $certDoc, 'download' => 1]))->assertForbidden();
        $this->actingAs($researcher)->get(route('documents.serve', $coverDoc))->assertForbidden();
        $this->actingAs($researcher)->get(route('documents.serve', ['document' => $coverDoc, 'download' => 1]))->assertForbidden();

        // Chair and Secretariat receive 200 on BOTH inline and ?download=1 for Certificate & Cover Letter
        foreach ([$chair, $secretariat] as $officer) {
            $this->actingAs($officer)->get(route('documents.serve', $certDoc))->assertOk();
            $this->actingAs($officer)->get(route('documents.serve', ['document' => $certDoc, 'download' => 1]))->assertOk();
            $this->actingAs($officer)->get(route('documents.serve', $coverDoc))->assertOk();
            $this->actingAs($officer)->get(route('documents.serve', ['document' => $coverDoc, 'download' => 1]))->assertOk();
        }

        // Researcher Dashboard shows Office Claiming notice & zero certificate URLs
        $certUrl = route('documents.serve', $certDoc);
        $coverUrl = route('documents.serve', $coverDoc);

        $dashRes = $this->actingAs($researcher)->get(route('researcher.dashboard'));
        $dashRes->assertOk();
        $dashRes->assertSee('Ethics Clearance Ready — Claim at REO Office');
        $dashRes->assertDontSee($certUrl, false);
        $dashRes->assertDontSee($coverUrl, false);

        // Researcher Workspace shows dignified Office Claiming notice card & zero certificate URLs
        $wsRes = $this->actingAs($researcher)->get(route('researcher.protocols.show', $protocol));
        $wsRes->assertOk();
        $wsRes->assertSee('Ethics Clearance Approved — Office Claiming Required');
        $wsRes->assertSee('2026-REO-0099');
        $wsRes->assertDontSee($certUrl, false);
        $wsRes->assertDontSee($coverUrl, false);
    }

    public function test_cms_image_resolution_and_legal_pages_render_live_sanitized_cms_edits(): void
    {
        $superAdmin = $this->createUserWithRole(UserRole::SuperAdmin);

        // 1. CmsContent::resolveImageUrl() across public assets, uploaded storage files, deduped storage/ prefixes, external URLs & traversal rejection
        Storage::fake('public');
        Storage::disk('public')->put('cms/sample-banner.png', 'fake-png-bytes');

        $this->assertSame(
            asset('images/reoc-nobg.png'),
            CmsContent::resolveImageUrl('images/reoc-nobg.png')
        );
        $this->assertSame(
            asset('storage/cms/sample-banner.png'),
            CmsContent::resolveImageUrl('cms/sample-banner.png')
        );
        $this->assertSame(
            asset('storage/cms/sample-banner.png'),
            CmsContent::resolveImageUrl('storage/cms/sample-banner.png')
        );
        $this->assertSame(
            asset('storage/cms/sample-banner.png'),
            CmsContent::resolveImageUrl('storage/storage/cms/sample-banner.png')
        );
        $this->assertSame(
            'https://cdn.wmsu.edu.ph/reo-seal.png',
            CmsContent::resolveImageUrl('https://cdn.wmsu.edu.ph/reo-seal.png')
        );
        $this->assertSame(
            asset('images/reoc-nobg.png'),
            CmsContent::resolveImageUrl('../../.env', 'images/reoc-nobg.png')
        );
        $this->assertSame(
            asset('images/reoc-nobg.png'),
            CmsContent::resolveImageUrl('storage/cms/does-not-exist.png', 'images/reoc-nobg.png')
        );

        // 2. Super Admin edits legal CMS content containing valid semantic HTML + malicious XSS vectors
        $termsPayload = '<h2 onclick="steal()">Live CMS Terms 2026</h2>'
            . '<script>alert("terms_xss")</script>'
            . '<p>All protocols comply with <a href="https://wmsu.edu.ph" target="_blank">WMSU Policy</a> '
            . 'and reject <a href="javascript:alert(1)">unsafe scripts</a>.</p>'
            . '<img src="x" onerror="alert(2)">';

        $privacyPayload = '<h2>Live CMS Privacy Policy 2026</h2>'
            . '<iframe src="https://evil.example/frame"></iframe>'
            . '<p style="color:red">Protected under <strong>RA 10173</strong>. '
            . '<a href="vbscript:msgbox(1)">Bad Link</a></p>';

        $this->actingAs($superAdmin)->postJson(route('super_admin.cms.update'), [
            'section' => 'legal',
            'entries' => [
                'terms_effective_date' => 'December 2026',
                'terms_content' => $termsPayload,
                'privacy_effective_date' => 'December 2026',
                'privacy_content' => $privacyPayload,
            ],
        ])->assertOk();

        // /terms renders 100% live CMS content with XSS stripped and safe links preserved
        $termsRes = $this->get(route('legal.terms'));
        $termsRes->assertOk();
        $termsRes->assertSee('December 2026');
        $termsRes->assertSee('Live CMS Terms 2026');
        $termsRes->assertSee('https://wmsu.edu.ph', false);
        $termsRes->assertSee('rel="noopener noreferrer"', false);
        $termsRes->assertDontSee('<script>', false);
        $termsRes->assertDontSee('terms_xss', false);
        $termsRes->assertDontSee('onclick=', false);
        $termsRes->assertDontSee('onerror=', false);
        $termsRes->assertDontSee('javascript:alert(1)', false);

        // /privacy renders 100% live CMS content with XSS stripped
        $privacyRes = $this->get(route('legal.privacy'));
        $privacyRes->assertOk();
        $privacyRes->assertSee('December 2026');
        $privacyRes->assertSee('Live CMS Privacy Policy 2026');
        $privacyRes->assertSee('<strong>RA 10173</strong>', false);
        $privacyRes->assertDontSee('<iframe', false);
        $privacyRes->assertDontSee('evil.example', false);
        $privacyRes->assertDontSee('vbscript:', false);
        $privacyRes->assertDontSee('style="color:red"', false);
    }

    public function test_mobile_app_page_workflow_svg_hygiene_and_wrapping_9_stage_pipeline_tabs(): void
    {
        $secretariat = $this->createUserWithRole(UserRole::Admin);

        // 1. GET /mobile-app returns HTTP 200 and GET / links directly to /mobile-app
        $mobileRes = $this->get(route('public.mobile_app'));
        $mobileRes->assertOk();
        $mobileRes->assertSee('WMSU REO Mobile App');
        $mobileRes->assertSee('Coming Soon');

        $homeRes = $this->get(route('home'));
        $homeRes->assertOk();
        $homeRes->assertSee(route('public.mobile_app'), false);

        // 2. workflow-flowchart-svg.blade.php (source & rendered HTML) has zero <feDropShadow> or <filter>
        $svgPartialPath = resource_path('views/public/partials/workflow-flowchart-svg.blade.php');
        $this->assertFileExists($svgPartialPath);
        $svgPartialSource = (string) file_get_contents($svgPartialPath);
        $this->assertStringNotContainsString('<feDropShadow', $svgPartialSource);
        $this->assertStringNotContainsString('<filter', $svgPartialSource);
        $homeRes->assertDontSee('<feDropShadow', false);
        $homeRes->assertDontSee('<filter', false);

        // 3. secretariat/pipeline.blade.php renders all 9 stage tabs in a wrapping flex-wrap bar with zero overflow-x-auto on stage tabs
        $pipelineRes = $this->actingAs($secretariat)->get(route('secretariat.pipeline'));
        $pipelineRes->assertOk();

        $expectedTabs = [
            'Awaiting Hardcopy',
            'Awaiting Classification',
            'Needs Reviewer',
            'Under Review',
            'Revision Pre-Check',
            'Reviewing Revisions',
            'Ready for Chair',
            'Approved',
            'Disapproved',
        ];
        foreach ($expectedTabs as $tabLabel) {
            $pipelineRes->assertSee($tabLabel);
        }

        $pipelineHtml = (string) $pipelineRes->getContent();
        $this->assertSame(9, substr_count($pipelineHtml, 'role="tab"'));

        $this->assertSame(
            1,
            preg_match('/<div[^>]*role="tablist"[^>]*>/s', $pipelineHtml, $tabListMatch),
            'Pipeline stage tablist container must be present.'
        );
        $tabListOpenTag = $tabListMatch[0];
        $this->assertStringContainsString('flex-wrap', $tabListOpenTag);
        $this->assertStringNotContainsString('overflow-x-auto', $tabListOpenTag);
    }
}
