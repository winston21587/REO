<?php

namespace Tests\Feature;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Enums\UserRole;
use App\Models\DocumentRequirement;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\ProtocolFeedback;
use App\Models\ProtocolReviewerAssignment;
use App\Models\ResearchCategory;
use App\Models\ReviewerDocumentRemark;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesReoFixtures;
use Tests\TestCase;

class ResumableUploadAndRevisionLifecycleTest extends TestCase
{
    use CreatesReoFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->bootPrivateStorage();
        $this->seedCoreLookupData();
    }

    public function test_health_and_csrf_token_endpoints(): void
    {
        $this->getJson(route('health'))
            ->assertOk()
            ->assertJson(['ok' => true])
            ->assertJsonStructure(['ok', 'status', 'timestamp', 'database']);

        $researcher = $this->createUserWithRole(UserRole::Researcher);

        $this->actingAs($researcher)
            ->getJson(route('api.csrf_token'))
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_chunked_upload_multi_chunk_valid_pdf_succeeds_and_spoofed_mime_is_rejected(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $protocolReq = DocumentRequirement::where('slug', 'research-protocol')->firstOrFail();

        // Real valid PDF > 2 MB so it splits into exactly 2 chunks (default 2 MB local chunk size)
        $largePdfBytes = $this->makeValidPdfBytes(2_200_000, 'Multi-Chunk Protocol PDF');
        $init = $this->actingAs($researcher)->postJson(route('api.uploads.init'), [
            'original_filename' => 'multi_chunk_protocol.pdf',
            'size_bytes' => strlen($largePdfBytes),
            'document_requirement_id' => $protocolReq->id,
        ]);

        $init->assertCreated()
            ->assertJson([
                'mode' => 'chunked',
                'total_chunks' => 2,
            ]);

        $token = (string) $init->json('token');
        $chunkSize = (int) $init->json('chunk_size');

        $chunk0 = substr($largePdfBytes, 0, $chunkSize);
        $chunk1 = substr($largePdfBytes, $chunkSize);

        $this->actingAs($researcher)->call(
            'PUT',
            route('api.uploads.chunk', ['token' => $token, 'index' => 0]),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'],
            $chunk0,
        )->assertOk()->assertJson(['index' => 0, 'uploaded_chunks' => [0], 'total_chunks' => 2]);

        $this->actingAs($researcher)->call(
            'PUT',
            route('api.uploads.chunk', ['token' => $token, 'index' => 1]),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'],
            $chunk1,
        )->assertOk()->assertJson(['index' => 1, 'uploaded_chunks' => [0, 1], 'total_chunks' => 2]);

        $complete = $this->actingAs($researcher)->postJson(route('api.uploads.complete', ['token' => $token]), [
            'sha256' => hash('sha256', $largePdfBytes),
        ]);

        $complete->assertOk()->assertJson([
            'token' => $token,
            'status' => 'completed',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($largePdfBytes),
            'sha256' => hash('sha256', $largePdfBytes),
        ]);

        // Spoofed MIME file (.pdf containing PHP webshell payload) MUST be rejected at complete!
        $spoofBytes = '<?php echo 1; ?>';
        $spoofInit = $this->actingAs($researcher)->postJson(route('api.uploads.init'), [
            'original_filename' => 'evil_spoof.pdf',
            'size_bytes' => strlen($spoofBytes),
            'document_requirement_id' => $protocolReq->id,
        ]);
        $spoofInit->assertCreated();
        $spoofToken = (string) $spoofInit->json('token');

        $this->actingAs($researcher)->call(
            'PUT',
            route('api.uploads.chunk', ['token' => $spoofToken, 'index' => 0]),
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_ACCEPT' => 'application/json'],
            $spoofBytes,
        )->assertOk();

        $this->actingAs($researcher)
            ->postJson(route('api.uploads.complete', ['token' => $spoofToken]))
            ->assertStatus(422);

        // Disallowed extension (.php) rejected immediately at init
        $this->actingAs($researcher)->postJson(route('api.uploads.init'), [
            'original_filename' => 'shell.php',
            'size_bytes' => strlen($spoofBytes),
        ])->assertStatus(422);
    }

    public function test_idempotent_initial_submission_replay_returns_same_protocol_without_duplicating_or_429(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $otherResearcher = $this->createUserWithRole(UserRole::Researcher);
        $undergradCategory = ResearchCategory::where('classification', 'Course Requirement')
            ->where('name', 'Undergraduate Thesis')
            ->firstOrFail();

        $stagedEntries = $this->stageMandatoryRequirementsForResearcher($researcher, includeOr: true);
        $idempotencyKey = (string) Str::uuid();
        $submissionPayload = [
            'study_title' => 'Idempotent Offline Submission Retry Verification Study',
            'research_category_id' => $undergradCategory->id,
            'research_type' => 'Mixed Methods',
            'adviser_name' => 'Dr. Ramon Cruz',
            'or_number' => 'OR-2026-IDEM1',
            'staged_uploads' => $stagedEntries,
        ];

        $firstSubmit = $this->actingAs($researcher)
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson(route('researcher.protocols.store'), $submissionPayload);

        $firstSubmit->assertCreated()
            ->assertJson(['status' => ProtocolStatus::PendingIntake->value]);

        $protocolId = (int) $firstSubmit->json('protocol_id');
        $this->assertSame(1, Protocol::count());

        // Immediate idempotent replay MUST return the exact same protocol without duplicating or tripping 429 cooldown!
        $replaySubmit = $this->actingAs($researcher)
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson(route('researcher.protocols.store'), $submissionPayload);

        $replaySubmit->assertStatus(201)
            ->assertJson(['protocol_id' => $protocolId]);
        $this->assertSame(1, Protocol::count());

        // Cross-researcher Idempotency-Key MUST NOT leak Researcher A's protocol to Researcher B!
        $otherEntries = $this->stageMandatoryRequirementsForResearcher($otherResearcher, includeOr: true);
        $crossSubmit = $this->actingAs($otherResearcher)
            ->withHeader('Idempotency-Key', $idempotencyKey)
            ->postJson(route('researcher.protocols.store'), array_merge($submissionPayload, [
                'study_title' => 'Other Researcher Hijack Key Attempt',
                'staged_uploads' => $otherEntries,
            ]));

        $crossSubmit->assertStatus(422);
        $this->assertNotSame(
            $protocolId,
            $crossSubmit->json('protocol_id'),
            'Cross-researcher Idempotency-Key collision must never return another researcher\'s protocol!'
        );
    }

    public function test_or_cv_zero_deadlock_full_lifecycle_and_delta_revisions(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher, [
            'first_name' => 'Elena',
            'last_name' => 'Investigator',
        ]);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $reviewer1 = $this->createUserWithRole(UserRole::Reviewer);
        $reviewer2 = $this->createUserWithRole(UserRole::Reviewer);
        $reviewer3 = $this->createUserWithRole(UserRole::Reviewer);

        $undergradCategory = ResearchCategory::where('classification', 'Course Requirement')
            ->where('name', 'Undergraduate Thesis')
            ->firstOrFail();
        $nationalCategory = ResearchCategory::where('classification', 'Funded Research')
            ->where('name', 'like', '%Nationally Funded%')
            ->firstOrFail();

        // 1. Initial Submission via POST /researcher/protocols
        $stagedEntries = $this->stageMandatoryRequirementsForResearcher($researcher, includeOr: true);
        $submissionPayload = [
            'study_title' => 'Community-Based Hypertension Prevention Study in Zamboanga',
            'research_category_id' => $undergradCategory->id,
            'research_type' => 'Mixed Methods',
            'adviser_name' => 'Dr. Ramon Cruz',
            'or_number' => 'OR-2026-0001',
            'staged_uploads' => $stagedEntries,
        ];

        $firstSubmit = $this->actingAs($researcher)
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson(route('researcher.protocols.store'), $submissionPayload);

        $firstSubmit->assertCreated()
            ->assertJson(['status' => ProtocolStatus::PendingIntake->value]);

        $protocolId = (int) $firstSubmit->json('protocol_id');
        $protocol = Protocol::findOrFail($protocolId);
        $this->assertSame(ProtocolStatus::PendingIntake, $protocol->status);
        $this->assertEquals(300.00, (float) $protocol->category_fee_snapshot);

        // 2. Zero-Deadlock OR Rejection -> Researcher Re-upload -> Secretariat Verification
        $this->actingAs($secretariat)->postJson(route('secretariat.or.reject', $protocol), [
            'remarks' => 'Receipt scan is blurry; please re-upload clear OR.',
        ])->assertOk();

        $protocol->refresh();
        $this->assertSame(OrStatus::Rejected, $protocol->or_status);
        $this->assertSame(ProtocolStatus::Incomplete, $protocol->status);

        $orReq = DocumentRequirement::where('slug', 'official-receipt')->firstOrFail();
        $stagedNewOr = $this->stageFileViaHttp(
            user: $researcher,
            filename: 'clear_or_receipt.pdf',
            bytes: $this->makeValidPdfBytes(0, 'Clear Official Receipt'),
            requirementId: $orReq->id,
            protocolId: $protocol->id,
            roleScope: DocumentScope::OfficialReceipt->value,
        );

        $this->actingAs($researcher)->postJson(route('researcher.protocols.or.store', $protocol), [
            'or_number' => 'OR-2026-9999',
            'token' => $stagedNewOr['token'],
        ])->assertOk()->assertJson([
            'ok' => true,
            'or_number' => 'OR-2026-9999',
            'or_status' => OrStatus::Pending->value,
        ]);

        $this->actingAs($secretariat)->postJson(route('secretariat.or.verify', $protocol), [
            'or_number' => 'OR-2026-9999',
        ])->assertOk();
        $this->assertSame(OrStatus::Verified, $protocol->fresh()->or_status);

        // 3. Zero-Deadlock CV Invalidation -> Researcher Classification Correction -> Fee Snapshot Update
        $this->actingAs($secretariat)->postJson(route('secretariat.cv.invalidate', $protocol), [
            'remarks' => 'CV indicates DOST-funded faculty investigator, not undergraduate thesis.',
        ])->assertOk();
        $this->assertSame('invalid', $protocol->fresh()->cv_status);

        $this->actingAs($researcher)->postJson(route('researcher.protocols.cv.correct', $protocol), [
            'research_category_id' => $nationalCategory->id,
            'project_type' => $nationalCategory->classification,
        ])->assertOk()->assertJson([
            'ok' => true,
            'category_fee' => (float) $nationalCategory->fee,
            'cv_status' => 'pending',
        ]);

        $protocol->refresh();
        $this->assertEquals((float) $nationalCategory->fee, (float) $protocol->category_fee_snapshot);
        $this->assertSame($nationalCategory->name, $protocol->category_name_snapshot);

        $this->actingAs($secretariat)->postJson(route('secretariat.cv.verify', $protocol))->assertOk();
        $this->assertSame('valid', $protocol->fresh()->cv_status);

        // 4. Intake Approve -> Hardcopy Log -> Chair Classifies Expedited
        $this->actingAs($secretariat)->postJson(route('secretariat.intake.approve', $protocol), [
            'appointment_date' => now()->addDays(2)->format('Y-m-d H:i'),
            'notes' => 'Bring 2 printed copies.',
        ])->assertOk();
        $this->assertSame(ProtocolStatus::AwaitingHardcopy, $protocol->fresh()->status);

        $this->actingAs($secretariat)->postJson(route('secretariat.protocols.hardcopy', $protocol), [
            'notes' => 'Physical folders logged.',
        ])->assertOk();
        $this->assertSame(ProtocolStatus::AwaitingClassification, $protocol->fresh()->status);

        $this->actingAs($chair)->postJson(route('chair.protocols.classify', $protocol), [
            'review_type' => ReviewType::Expedited->value,
            'notes' => 'Minimal risk community study; Expedited review.',
        ])->assertOk();
        $this->assertSame(ProtocolStatus::NeedsReviewer, $protocol->fresh()->status);
        $this->assertSame(ReviewType::Expedited, $protocol->fresh()->review_type);

        // 5. Additive Reviewer Assignment (NEVER wipes completed reviewer state!)
        $this->actingAs($secretariat)->postJson(route('secretariat.protocols.assign_reviewers', $protocol), [
            'reviewer_ids' => [$reviewer1->id, $reviewer3->id],
        ])->assertOk();
        $this->assertSame(ProtocolStatus::UnderReview, $protocol->fresh()->status);

        $protocolReq = DocumentRequirement::where('slug', 'research-protocol')->firstOrFail();
        $v1Doc = ProtocolDocument::where('protocol_id', $protocol->id)
            ->where('document_requirement_id', $protocolReq->id)
            ->where('is_current', true)
            ->firstOrFail();

        // Reviewer 1 saves per-document remark on v1 and completes evaluation
        $this->actingAs($reviewer1)->postJson(route('reviewer.protocols.remark', [$protocol, $v1Doc]), [
            'remarks' => 'Please clarify data anonymization in Section 4.',
            'action_required' => true,
        ])->assertOk();

        $this->actingAs($reviewer1)->postJson(route('reviewer.protocols.complete', $protocol), [
            'decision' => 'minor_modifications',
            'summary_remarks' => 'Clarify anonymization and consent withdrawal.',
        ])->assertOk();

        $rev1AssignmentBefore = ProtocolReviewerAssignment::where('protocol_id', $protocol->id)
            ->where('reviewer_id', $reviewer1->id)
            ->firstOrFail();
        $this->assertSame('completed', $rev1AssignmentBefore->status);
        $this->assertSame(ProtocolStatus::UnderReview, $protocol->fresh()->status);

        // Secretariat additively assigns Reviewer 2 (even re-submitting Reviewer 1 ID) -> Reviewer 1 stays COMPLETED!
        $this->actingAs($secretariat)->postJson(route('secretariat.protocols.assign_reviewers', $protocol), [
            'reviewer_ids' => [$reviewer1->id, $reviewer2->id],
        ])->assertOk();

        $rev1AssignmentAfter = $rev1AssignmentBefore->fresh();
        $this->assertSame('completed', $rev1AssignmentAfter->status);
        $this->assertSame('minor_modifications', $rev1AssignmentAfter->decision);
        $this->assertNotNull($rev1AssignmentAfter->completed_at);
        $this->assertSame(1, $rev1AssignmentAfter->blind_slot_number);

        // Remaining reviewers complete -> transitions automatically to ReadyForChairDecision
        $this->actingAs($reviewer2)->postJson(route('reviewer.protocols.complete', $protocol), [
            'decision' => 'minor_modifications',
            'summary_remarks' => 'Update informed consent reading level.',
        ])->assertOk();

        $this->actingAs($reviewer3)->postJson(route('reviewer.protocols.complete', $protocol), [
            'decision' => 'approved',
            'summary_remarks' => 'No major ethical concerns.',
        ])->assertOk();

        $this->assertSame(ProtocolStatus::ReadyForChairDecision, $protocol->fresh()->status);

        // Certificate issuance MUST return 403 before Approved verdict!
        $this->actingAs($chair)->postJson(route('chair.protocols.certificate', $protocol), [])
            ->assertStatus(403);

        // 6. Chair issues Modifications Required + UTF-8 Recommendation Letter
        $this->actingAs($chair)->postJson(route('chair.protocols.verdict', $protocol), [
            'decision' => 'modifications_required',
            'synthesis_notes' => 'Address data anonymization and consent reading level per Niño & Peña standards.',
            'revision_deadline' => now()->addDays(14)->toDateString(),
        ])->assertOk();
        $this->assertSame(ProtocolStatus::WaitingForRevision, $protocol->fresh()->status);

        $recLetterRes = $this->actingAs($chair)->postJson(route('chair.protocols.recommendation_letter', $protocol), [
            'title' => 'Community-Based Hypertension Prevention — Zamboanga del Sur (Niño & Peña)',
            'review_type' => 'Expedited Review',
            'num_sets' => '2 sets',
            'envelope_type' => 'Long Brown Envelope',
            'extra_notes' => 'Address anonymization — see reviewer remarks.',
            'ethics_review_1' => ['1', '3'],
            'ethics_review_2' => ['2', '5'],
            'recommended_actions' => ['1'],
            'deadline' => now()->addDays(14)->toDateString(),
            'move_to_waiting_for_revision' => false,
        ]);
        $recLetterRes->assertCreated();

        $recLetterDoc = ProtocolDocument::findOrFail((int) $recLetterRes->json('document.id'));
        $this->assertSame(DocumentScope::RecommendationLetter, $recLetterDoc->role_scope);
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($recLetterDoc->storage_key));

        // 7. Immutable Delta Revision: Researcher uploads ONLY 1 revised file replacing v1
        $stagedV2 = $this->stageFileViaHttp(
            user: $researcher,
            filename: 'research_protocol_v2.pdf',
            bytes: $this->makeValidPdfBytes(0, 'Revised Protocol Version 2'),
            requirementId: $protocolReq->id,
            protocolId: $protocol->id,
        );

        $attachV2 = $this->actingAs($researcher)->postJson(route('researcher.protocols.documents.attach', $protocol), [
            'token' => $stagedV2['token'],
            'document_requirement_id' => $protocolReq->id,
            'supersedes_document_id' => $v1Doc->id,
        ]);
        $attachV2->assertCreated();

        $v2Doc = ProtocolDocument::findOrFail((int) $attachV2->json('document.id'));
        $v1Doc->refresh();

        // Immutable audit assertions: v2 supersedes v1, v1 row preserved, remarks preserved!
        $this->assertSame(2, $v2Doc->version);
        $this->assertSame($v1Doc->id, $v2Doc->supersedes_document_id);
        $this->assertTrue($v2Doc->is_current);
        $this->assertFalse($v1Doc->is_current);
        $this->assertNull($v1Doc->deleted_at);
        $this->assertSame(1, ReviewerDocumentRemark::where('protocol_document_id', $v1Doc->id)->count());

        // Researcher submits delta revision round -> RevisionSubmitted
        $this->actingAs($researcher)->postJson(route('researcher.protocols.revisions.submit', $protocol), [
            'researcher_notes' => 'Updated Section 4 anonymization protocol in v2.',
        ])->assertOk()->assertJson([
            'ok' => true,
            'status' => ProtocolStatus::RevisionSubmitted->value,
            'current_revision_round' => 1,
        ]);

        // 8. Secretariat Revision Pre-Check: dispatch_reviewers -> Reviewers re-evaluate -> Chair Approves -> Certificate
        $this->actingAs($secretariat)->postJson(route('secretariat.protocols.screen_revision', $protocol), [
            'action' => 'dispatch_reviewers',
            'notes' => 'Revision v2 verified complete; dispatched for re-evaluation.',
        ])->assertOk()->assertJson(['status' => ProtocolStatus::ReviewingRevisions->value]);

        // Reviewers re-evaluate round 1 (all 3 were reset to assigned for round 1)
        foreach ([$reviewer1, $reviewer2, $reviewer3] as $rev) {
            $this->actingAs($rev)->postJson(route('reviewer.protocols.complete', $protocol), [
                'decision' => 'approved',
                'summary_remarks' => 'All requested revisions satisfactorily addressed.',
            ])->assertOk();
        }

        $this->assertSame(ProtocolStatus::ReadyForChairDecision, $protocol->fresh()->status);

        // Chair approves
        $this->actingAs($chair)->postJson(route('chair.protocols.verdict', $protocol), [
            'decision' => 'approved',
            'synthesis_notes' => 'Unanimous approval after Revision Round 1.',
        ])->assertOk();
        $this->assertSame(ProtocolStatus::Approved, $protocol->fresh()->status);

        // Chair issues Expedited Clearance Certificate package
        $certRes = $this->actingAs($chair)->postJson(route('chair.protocols.certificate', $protocol), [
            'pickup_date' => now()->addDays(3)->toDateString(),
        ]);
        $certRes->assertCreated()->assertJson(['ok' => true]);

        $protocol->refresh();
        $this->assertNotNull($protocol->reoc_code);
        $this->assertNotNull($protocol->approved_at);
        $this->assertNotNull($protocol->expires_at);
        $this->assertSame($protocol->approved_at->copy()->addYear()->toDateString(), $protocol->expires_at->toDateString());

        $certDoc = ProtocolDocument::findOrFail((int) $certRes->json('certificate.id'));
        $coverDoc = ProtocolDocument::findOrFail((int) $certRes->json('cover_letter.id'));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($certDoc->storage_key));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($coverDoc->storage_key));
    }

    public function test_secretariat_fast_track_chair_revision_screening(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $category = $this->defaultCategory();

        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-6001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'study_title' => 'Minor Typographical Revision Fast-Track Protocol',
            'status' => ProtocolStatus::WaitingForRevision,
            'review_type' => ReviewType::Expedited,
        ]);

        // Submit revision notes directly -> RevisionSubmitted
        $this->actingAs($researcher)->postJson(route('researcher.protocols.revisions.submit', $protocol), [
            'researcher_notes' => 'Corrected typographical formatting on title page as requested.',
        ])->assertOk();
        $this->assertSame(ProtocolStatus::RevisionSubmitted, $protocol->fresh()->status);

        // Secretariat fast-tracks straight to Committee Chair
        $this->actingAs($secretariat)->postJson(route('secretariat.protocols.screen_revision', $protocol), [
            'action' => 'fast_track_chair',
            'notes' => 'Minor clerical revision verified; routing directly to Chair.',
        ])->assertOk()->assertJson(['status' => ProtocolStatus::ReadyForChairDecision->value]);

        // Chair approves immediately
        $this->actingAs($chair)->postJson(route('chair.protocols.verdict', $protocol), [
            'decision' => 'approved',
            'synthesis_notes' => 'Verified minor correction; approved.',
        ])->assertOk();
        $this->assertSame(ProtocolStatus::Approved, $protocol->fresh()->status);
    }

    public function test_exempt_and_full_board_certificate_pathways_persist_codes_and_generate_pdfs(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $category = $this->defaultCategory();

        // Pathway 1: Exempt Review (classifying as Exempt goes directly to ReadyForChairDecision!)
        $exemptProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-7001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'study_title' => 'Secondary Public Dataset Analysis (Exempt Track)',
            'status' => ProtocolStatus::AwaitingClassification,
            'review_type' => ReviewType::Unassigned,
        ]);

        $this->actingAs($chair)->postJson(route('chair.protocols.classify', $exemptProtocol), [
            'review_type' => ReviewType::Exempt->value,
        ])->assertOk();
        $this->assertSame(ProtocolStatus::ReadyForChairDecision, $exemptProtocol->fresh()->status);

        $this->actingAs($chair)->postJson(route('chair.protocols.verdict', $exemptProtocol), [
            'decision' => 'approved',
            'synthesis_notes' => 'Qualifies for exemption under SOP 04.',
        ])->assertOk();

        $exemptCertRes = $this->actingAs($chair)->postJson(route('chair.protocols.certificate', $exemptProtocol), []);
        $exemptCertRes->assertCreated();
        $exemptProtocol->refresh();
        $this->assertNotNull($exemptProtocol->reoc_code);
        $this->assertNotNull($exemptProtocol->approved_at);
        $this->assertNotNull($exemptProtocol->expires_at);
        $exemptCertDoc = ProtocolDocument::findOrFail((int) $exemptCertRes->json('certificate.id'));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($exemptCertDoc->storage_key));

        // Pathway 2: Full Board Review
        $fullBoardProtocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-7002',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'study_title' => 'Clinical Intervention Involving Vulnerable Populations (Full Board)',
            'status' => ProtocolStatus::ReadyForChairDecision,
            'review_type' => ReviewType::FullBoard,
        ]);

        $this->actingAs($chair)->postJson(route('chair.protocols.verdict', $fullBoardProtocol), [
            'decision' => 'approved',
            'synthesis_notes' => 'Approved en banc by WMSU REO Full Board.',
        ])->assertOk();

        $fbCertRes = $this->actingAs($chair)->postJson(route('chair.protocols.certificate', $fullBoardProtocol), []);
        $fbCertRes->assertCreated();
        $fullBoardProtocol->refresh();
        $this->assertNotNull($fullBoardProtocol->reoc_code);
        $this->assertNotNull($fullBoardProtocol->approved_at);
        $this->assertNotNull($fullBoardProtocol->expires_at);
        $fbCertDoc = ProtocolDocument::findOrFail((int) $fbCertRes->json('certificate.id'));
        $this->assertStringStartsWith('%PDF-', (string) Storage::disk('private')->get($fbCertDoc->storage_key));
    }

    public function test_chair_disapproval_persists_protocol_feedback_user_id_without_sql_error(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $category = $this->defaultCategory();

        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-8001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'study_title' => 'Unmitigated High-Risk Protocol For Disapproval Test',
            'status' => ProtocolStatus::ReadyForChairDecision,
            'review_type' => ReviewType::FullBoard,
        ]);

        $res = $this->actingAs($chair)->postJson(route('chair.protocols.verdict', $protocol), [
            'decision' => 'disapproved',
            'remarks' => 'Unacceptable risk-to-benefit ratio without participant safety safeguards.',
        ]);

        $res->assertOk()->assertJson([
            'ok' => true,
            'status' => ProtocolStatus::Disapproved->value,
            'chair_decision' => 'disapproved',
        ]);

        $feedback = ProtocolFeedback::where('protocol_id', $protocol->id)
            ->where('category', 'chair_verdict')
            ->firstOrFail();

        $this->assertSame($chair->id, $feedback->user_id);
        $this->assertSame(UserRole::Chair->value, $feedback->author_role);
        $this->assertStringContainsString('Unacceptable risk-to-benefit ratio', $feedback->message);
    }
}
