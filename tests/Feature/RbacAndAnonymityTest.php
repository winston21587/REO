<?php

namespace Tests\Feature;

use App\Enums\DocumentScope;
use App\Enums\OrStatus;
use App\Enums\ProtocolStatus;
use App\Enums\ReviewType;
use App\Enums\RevisionStatus;
use App\Enums\UserRole;
use App\Mail\AccountProvisionedMail;
use App\Models\DocumentRequirement;
use App\Models\Meeting;
use App\Models\MeetingAgendaItem;
use App\Models\MeetingAttendee;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\ProtocolReviewerAssignment;
use App\Models\ProtocolRevision;
use App\Models\ResearchCategory;
use App\Models\ReviewerDocumentRemark;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReoFixtures;
use Tests\TestCase;

class RbacAndAnonymityTest extends TestCase
{
    use CreatesReoFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootPrivateStorage();
        $this->seedCoreLookupData();
    }

    public function test_idor_guards_block_researcher_b_from_researcher_a_protocol_files_and_actions(): void
    {
        $researcherA = $this->createUserWithRole(UserRole::Researcher, [
            'first_name' => 'AlphaInvestigator',
            'last_name' => 'UniqueOwnerA',
            'email' => 'alpha.owner@wmsu.edu.ph',
        ]);
        $researcherB = $this->createUserWithRole(UserRole::Researcher, [
            'first_name' => 'BetaAttacker',
            'last_name' => 'UnauthorizedB',
            'email' => 'beta.intruder@wmsu.edu.ph',
        ]);

        $category = $this->defaultCategory();
        $altCategory = ResearchCategory::where('id', '!=', $category->id)->firstOrFail();

        $protocolA = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-1001',
            'researcher_id' => $researcherA->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Confidential Study Owned By Researcher A',
            'status' => ProtocolStatus::Incomplete,
            'or_status' => OrStatus::Rejected,
            'cv_status' => 'invalid',
        ]);

        $revision = ProtocolRevision::create([
            'protocol_id' => $protocolA->id,
            'round_number' => 0,
            'status' => RevisionStatus::Draft,
        ]);

        $pdfBytes = $this->makeValidPdfBytes(0, 'Researcher A Secret Protocol');
        $storageKey = "protocols/{$protocolA->id}/secret-doc.pdf";
        Storage::disk('private')->put($storageKey, $pdfBytes);

        $req = DocumentRequirement::where('slug', 'research-protocol')->firstOrFail();

        $docA = ProtocolDocument::create([
            'protocol_id' => $protocolA->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $req->id,
            'slot_label_snapshot' => $req->name,
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => $storageKey,
            'original_filename' => 'protocol_a.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcherA->id,
            'is_visible_to_researcher' => true,
        ]);

        $notifA = UserNotification::create([
            'user_id' => $researcherA->id,
            'protocol_id' => $protocolA->id,
            'title' => 'Private Notification A',
            'message' => 'For Researcher A only.',
            'type' => 'info',
            'is_read' => false,
        ]);

        // Researcher B gets 403 on every IDOR surface
        $this->actingAs($researcherB)->get(route('researcher.protocols.show', $protocolA))->assertStatus(403);
        $this->actingAs($researcherB)->get(route('documents.serve', $docA))->assertStatus(403);
        $this->actingAs($researcherB)->get(route('documents.serve', ['document' => $docA->id, 'download' => 1]))->assertStatus(403);
        $this->actingAs($researcherB)->postJson(route('researcher.protocols.cv.correct', $protocolA), [
            'research_category_id' => $altCategory->id,
            'adviser_name' => 'Dr. Spoofed',
        ])->assertStatus(403);
        $this->actingAs($researcherB)->postJson(route('researcher.protocols.or.store', $protocolA), [
            'or_number' => 'OR-HIJACK-999',
        ])->assertStatus(403);
        $this->actingAs($researcherB)->deleteJson(route('researcher.protocols.documents.destroy', [$protocolA, $docA]))->assertStatus(403);
        $this->actingAs($researcherB)->postJson(route('notifications.read', $notifA))->assertStatus(403);

        // Meanwhile Researcher A CAN view and stream own file
        $this->actingAs($researcherA)->get(route('researcher.protocols.show', $protocolA))->assertOk();
        $this->actingAs($researcherA)->get(route('documents.serve', $docA))->assertOk();
    }

    public function test_sop_4_3_researcher_isolation_hides_reviewer_evaluations_and_reviewer_pii(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $reviewer1 = $this->createUserWithRole(UserRole::Reviewer, [
            'first_name' => 'SecretReviewerOneFirst',
            'last_name' => 'ConfidentialSurnameOne',
            'email' => 'secret.rev.one@wmsu.edu.ph',
        ]);
        $reviewer2 = $this->createUserWithRole(UserRole::Reviewer, [
            'first_name' => 'SecretReviewerTwoFirst',
            'last_name' => 'ConfidentialSurnameTwo',
            'email' => 'secret.rev.two@wmsu.edu.ph',
        ]);

        $category = $this->defaultCategory();
        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-2001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Mixed Methods',
            'study_title' => 'SOP 4.3 Researcher Anonymity Verification Protocol',
            'status' => ProtocolStatus::WaitingForRevision,
            'review_type' => ReviewType::Expedited,
        ]);

        $revision = ProtocolRevision::create([
            'protocol_id' => $protocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::Closed,
        ]);

        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewer1->id,
            'revision_round' => 0,
            'blind_slot_number' => 1,
            'status' => 'completed',
            'decision' => 'minor_modifications',
            'summary_remarks' => 'Please clarify participant debriefing procedures.',
            'completed_at' => now(),
        ]);

        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewer2->id,
            'revision_round' => 0,
            'blind_slot_number' => 2,
            'status' => 'completed',
            'decision' => 'minor_modifications',
            'summary_remarks' => 'Strengthen data retention clause.',
            'completed_at' => now(),
        ]);

        $req = DocumentRequirement::where('slug', 'research-protocol')->firstOrFail();
        $pdfBytes = $this->makeValidPdfBytes(0, 'Protocol File');
        Storage::disk('private')->put("protocols/{$protocol->id}/main.pdf", $pdfBytes);
        Storage::disk('private')->put("protocols/{$protocol->id}/rev_eval.pdf", $pdfBytes);

        $protocolDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $req->id,
            'slot_label_snapshot' => $req->name,
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/main.pdf",
            'original_filename' => 'study_protocol.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcher->id,
            'is_visible_to_researcher' => true,
        ]);

        ReviewerDocumentRemark::create([
            'protocol_document_id' => $protocolDoc->id,
            'reviewer_id' => $reviewer1->id,
            'remarks' => 'Revise section 3.2 sampling justification.',
            'action_required' => true,
        ]);

        $confidentialEval = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => null,
            'slot_label_snapshot' => 'Confidential Reviewer Evaluation Sheet',
            'role_scope' => DocumentScope::ReviewerEvaluation,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/rev_eval.pdf",
            'original_filename' => 'confidential_eval_sheet.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $reviewer1->id,
            'is_visible_to_researcher' => false,
        ]);

        // Researcher gets 403 on confidential reviewer evaluation upload (inline & download)
        $this->actingAs($researcher)->get(route('documents.serve', $confidentialEval))->assertStatus(403);
        $this->actingAs($researcher)->get(route('documents.serve', ['document' => $confidentialEval->id, 'download' => 1]))->assertStatus(403);

        // Researcher protocol workspace MUST show "Reviewer 1" and ZERO reviewer PII or confidential eval file
        $workspaceRes = $this->actingAs($researcher)->get(route('researcher.protocols.show', $protocol));
        $workspaceRes->assertOk();
        $workspaceRes->assertSee('Reviewer 1');
        $workspaceRes->assertSee('Revise section 3.2 sampling justification.');
        $workspaceRes->assertDontSee('SecretReviewerOneFirst');
        $workspaceRes->assertDontSee('ConfidentialSurnameOne');
        $workspaceRes->assertDontSee('secret.rev.one@wmsu.edu.ph');
        $workspaceRes->assertDontSee('SecretReviewerTwoFirst');
        $workspaceRes->assertDontSee('ConfidentialSurnameTwo');
        $workspaceRes->assertDontSee('secret.rev.two@wmsu.edu.ph');
        $workspaceRes->assertDontSee('confidential_eval_sheet.pdf');
    }

    public function test_sop_4_3_reviewer_blind_evaluation_and_document_view_download_permissions(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher, [
            'first_name' => 'MaskedPiFirstName',
            'last_name' => 'MaskedPiLastName',
            'email' => 'masked.pi.secret@wmsu.edu.ph',
        ], [
            'contact_number' => '09998887777',
        ]);

        $reviewerA = $this->createUserWithRole(UserRole::Reviewer, [
            'email' => 'blind.rev.a@reo.wmsu.edu.ph',
        ], [
            'show_researcher_identity' => false,
        ]);
        $reviewerB = $this->createUserWithRole(UserRole::Reviewer, [
            'email' => 'blind.rev.b@reo.wmsu.edu.ph',
        ], [
            'show_researcher_identity' => false,
        ]);
        $unassignedReviewer = $this->createUserWithRole(UserRole::Reviewer, [
            'email' => 'unassigned.rev@reo.wmsu.edu.ph',
        ]);

        $category = $this->defaultCategory();
        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-3001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Clinical / Biomedical',
            'study_title' => 'Blind Review Enforcement Study',
            'status' => ProtocolStatus::UnderReview,
            'review_type' => ReviewType::Expedited,
        ]);

        $revision = ProtocolRevision::create([
            'protocol_id' => $protocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::UnderReview,
        ]);

        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewerA->id,
            'revision_round' => 0,
            'blind_slot_number' => 1,
            'status' => 'assigned',
        ]);
        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewerB->id,
            'revision_round' => 0,
            'blind_slot_number' => 2,
            'status' => 'assigned',
        ]);

        // Add meeting agenda item to verify blind enforcement on reviewer meetings too
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $meeting = Meeting::create([
            'title' => 'Regular REO En Banc Session',
            'type' => 'Regular',
            'meeting_date' => now()->addDays(5),
            'venue' => 'REO Board Room',
            'status' => 'Scheduled',
            'agenda_status' => 'Final',
            'created_by' => $secretariat->id,
        ]);
        MeetingAgendaItem::create([
            'meeting_id' => $meeting->id,
            'protocol_id' => $protocol->id,
            'section' => 'Protocol Deliberation',
            'content' => 'Review of assigned expedited protocol.',
            'sort_order' => 1,
        ]);
        MeetingAttendee::create([
            'meeting_id' => $meeting->id,
            'user_id' => $reviewerA->id,
            'role' => 'reviewer',
            'status' => 'Invited',
        ]);

        $cvReq = DocumentRequirement::where('slug', 'curriculum-vitae')->firstOrFail();
        $orReq = DocumentRequirement::where('slug', 'official-receipt')->firstOrFail();
        $viewOnlyReq = DocumentRequirement::create([
            'slug' => 'view-only-instrument',
            'name' => 'Restricted View-Only Instrument',
            'file_type' => 'PDF',
            'is_mandatory' => false,
            'is_multiple' => false,
            'is_viewable_for_reviewer' => true,
            'is_downloadable_for_reviewer' => false,
            'sort_order' => 99,
            'is_active' => true,
        ]);

        $pdfBytes = $this->makeValidPdfBytes(0, 'Document Content');
        foreach (['cv.pdf', 'or.pdf', 'view_only.pdf', 'peer_eval.pdf'] as $name) {
            Storage::disk('private')->put("protocols/{$protocol->id}/{$name}", $pdfBytes);
        }

        $cvDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $cvReq->id,
            'slot_label_snapshot' => $cvReq->name,
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/cv.pdf",
            'original_filename' => 'pi_cv_secret.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcher->id,
            'is_visible_to_researcher' => true,
        ]);

        $orDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $orReq->id,
            'slot_label_snapshot' => $orReq->name,
            'role_scope' => DocumentScope::OfficialReceipt,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/or.pdf",
            'original_filename' => 'cashier_receipt.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcher->id,
            'is_visible_to_researcher' => true,
        ]);

        $viewOnlyDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $viewOnlyReq->id,
            'slot_label_snapshot' => $viewOnlyReq->name,
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/view_only.pdf",
            'original_filename' => 'view_only_instrument.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcher->id,
            'is_visible_to_researcher' => true,
        ]);

        $peerEvalDoc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => null,
            'slot_label_snapshot' => 'Peer Confidential Evaluation',
            'role_scope' => DocumentScope::ReviewerEvaluation,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/peer_eval.pdf",
            'original_filename' => 'peer_reviewer_b_eval.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $reviewerB->id,
            'is_visible_to_researcher' => false,
        ]);

        // Reviewer A gets 403 on CV & OR (is_viewable_for_reviewer=false) and on peer Reviewer B's eval
        $this->actingAs($reviewerA)->get(route('documents.serve', $cvDoc))->assertStatus(403);
        $this->actingAs($reviewerA)->get(route('documents.serve', $orDoc))->assertStatus(403);
        $this->actingAs($reviewerA)->get(route('documents.serve', $peerEvalDoc))->assertStatus(403);

        // Viewable=true, Downloadable=false -> inline preview 200, download=1 -> 403!
        $this->actingAs($reviewerA)->get(route('documents.serve', $viewOnlyDoc))->assertOk();
        $this->actingAs($reviewerA)->get(route('documents.serve', ['document' => $viewOnlyDoc->id, 'download' => 1]))->assertStatus(403);

        // Unassigned reviewer gets 403 on workspace and viewable documents
        $this->actingAs($unassignedReviewer)->get(route('reviewer.protocols.show', $protocol))->assertStatus(403);
        $this->actingAs($unassignedReviewer)->get(route('documents.serve', $viewOnlyDoc))->assertStatus(403);

        // Blind Evaluation: ZERO researcher PII on Reviewer Dashboard, Workspace, and Meetings!
        foreach ([
            route('reviewer.dashboard'),
            route('reviewer.protocols.show', $protocol),
            route('reviewer.meetings.index'),
        ] as $url) {
            $res = $this->actingAs($reviewerA)->get($url);
            $res->assertOk();
            $res->assertDontSee('MaskedPiFirstName');
            $res->assertDontSee('MaskedPiLastName');
            $res->assertDontSee('masked.pi.secret@wmsu.edu.ph');
            $res->assertDontSee('09998887777');
            $res->assertDontSee('pi_cv_secret.pdf');
            $res->assertDontSee('cashier_receipt.pdf');
        }
    }

    public function test_reviewer_completion_lock_and_approved_protocol_revert_protection(): void
    {
        $researcher = $this->createUserWithRole(UserRole::Researcher);
        $reviewerA = $this->createUserWithRole(UserRole::Reviewer);
        $reviewerB = $this->createUserWithRole(UserRole::Reviewer);
        $secretariat = $this->createUserWithRole(UserRole::Admin);

        $category = $this->defaultCategory();
        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-4001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'research_type' => 'Quantitative',
            'study_title' => 'Completion Lock Enforcement Study',
            'status' => ProtocolStatus::UnderReview,
            'review_type' => ReviewType::Expedited,
        ]);

        $revision = ProtocolRevision::create([
            'protocol_id' => $protocol->id,
            'round_number' => 0,
            'status' => RevisionStatus::UnderReview,
        ]);

        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewerA->id,
            'revision_round' => 0,
            'blind_slot_number' => 1,
            'status' => 'assigned',
        ]);
        ProtocolReviewerAssignment::create([
            'protocol_id' => $protocol->id,
            'reviewer_id' => $reviewerB->id,
            'revision_round' => 0,
            'blind_slot_number' => 2,
            'status' => 'assigned',
        ]);

        $req = DocumentRequirement::where('slug', 'research-protocol')->firstOrFail();
        $pdfBytes = $this->makeValidPdfBytes();
        Storage::disk('private')->put("protocols/{$protocol->id}/p.pdf", $pdfBytes);

        $doc = ProtocolDocument::create([
            'protocol_id' => $protocol->id,
            'revision_id' => $revision->id,
            'document_requirement_id' => $req->id,
            'slot_label_snapshot' => $req->name,
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/{$protocol->id}/p.pdf",
            'original_filename' => 'protocol.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => strlen($pdfBytes),
            'sha256' => hash('sha256', $pdfBytes),
            'uploaded_by' => $researcher->id,
            'is_visible_to_researcher' => true,
        ]);

        // Reviewer A attaches an evaluation sheet before completing
        $stagedBefore = $this->stageFileViaHttp(
            user: $reviewerA,
            filename: 'eval_sheet_a.pdf',
            bytes: $pdfBytes,
            protocolId: $protocol->id,
            roleScope: DocumentScope::ReviewerEvaluation->value,
        );
        $attachRes = $this->actingAs($reviewerA)->postJson(route('reviewer.protocols.attach_evaluation', $protocol), [
            'token' => $stagedBefore['token'],
        ]);
        $attachRes->assertCreated();
        $evalDocId = (int) $attachRes->json('document.id');

        // Reviewer A completes evaluation
        $this->actingAs($reviewerA)->postJson(route('reviewer.protocols.complete', $protocol), [
            'decision' => 'approved',
            'summary_remarks' => 'Ethically sound methodology and consent.',
        ])->assertOk();

        // Protocol remains UnderReview because Reviewer B has not finished yet
        $this->assertSame(ProtocolStatus::UnderReview, $protocol->fresh()->status);

        // Once locked, Reviewer A gets 403 on remark, init upload for protocol, attach, delete, and re-complete!
        $this->actingAs($reviewerA)->postJson(route('reviewer.protocols.remark', [$protocol, $doc]), [
            'remarks' => 'Attempted post-lock edit',
            'action_required' => false,
        ])->assertStatus(403);

        $this->actingAs($reviewerA)->postJson(route('api.uploads.init'), [
            'original_filename' => 'late_eval.pdf',
            'size_bytes' => strlen($pdfBytes),
            'protocol_id' => $protocol->id,
            'role_scope' => DocumentScope::ReviewerEvaluation->value,
        ])->assertStatus(403);

        $this->actingAs($reviewerA)->postJson(route('reviewer.protocols.attach_evaluation', $protocol), [
            'token' => $stagedBefore['token'],
        ])->assertStatus(403);

        $this->actingAs($reviewerA)->deleteJson(route('reviewer.protocols.delete_evaluation', [$protocol, $evalDocId]))
            ->assertStatus(403);

        $this->actingAs($reviewerA)->postJson(route('reviewer.protocols.complete', $protocol), [
            'decision' => 'disapproved',
            'summary_remarks' => 'Attempted override',
        ])->assertStatus(403);

        // Approved protocol cannot be reverted by Reviewer (403) OR by Secretariat (422, status remains Approved)
        $protocol->forceFill(['status' => ProtocolStatus::Approved, 'chair_decision' => 'approved'])->save();

        $this->actingAs($reviewerA)->postJson(route('secretariat.protocols.revert', $protocol), [
            'target_status' => ProtocolStatus::UnderReview->value,
            'reason' => 'Unauthorized revert by reviewer',
        ])->assertStatus(403);

        $this->actingAs($secretariat)->postJson(route('secretariat.protocols.revert', $protocol), [
            'target_status' => ProtocolStatus::UnderReview->value,
            'reason' => 'Secretariat cannot revert terminal Approved verdict',
        ])->assertStatus(422);

        $this->assertSame(ProtocolStatus::Approved, $protocol->fresh()->status);
    }

    public function test_secretariat_boundaries_on_directory_and_chair_routes(): void
    {
        $secretariat = $this->createUserWithRole(UserRole::Admin);
        $otherAdmin = $this->createUserWithRole(UserRole::Admin);
        $chair = $this->createUserWithRole(UserRole::Chair);
        $superAdmin = $this->createUserWithRole(UserRole::SuperAdmin);
        $reviewer = $this->createUserWithRole(UserRole::Reviewer);
        $researcher = $this->createUserWithRole(UserRole::Researcher);

        // Secretariat CAN manage researcher accounts (update, toggle, archive)
        $this->actingAs($secretariat)
            ->patchJson(route('secretariat.directory.update', $researcher), [
                'first_name' => 'UpdatedResearcher',
                'last_name' => 'Profile',
                'email' => $researcher->email,
                'affiliation_type' => 'internal',
            ])->assertOk();

        $this->actingAs($secretariat)
            ->postJson(route('secretariat.directory.toggle', $researcher))
            ->assertOk()
            ->assertJson(['is_active' => false]);

        $this->actingAs($secretariat)
            ->deleteJson(route('secretariat.directory.destroy', $researcher))
            ->assertOk();
        $this->assertSoftDeleted('users', ['id' => $researcher->id]);

        // Secretariat gets 403 editing, toggling, or deleting admin / chair / super_admin / reviewer
        foreach ([$otherAdmin, $chair, $superAdmin, $reviewer] as $protectedAccount) {
            $this->actingAs($secretariat)
                ->patchJson(route('secretariat.directory.update', $protectedAccount), [
                    'first_name' => 'Hijack',
                    'last_name' => 'Attempt',
                    'email' => $protectedAccount->email,
                ])->assertStatus(403);

            $this->actingAs($secretariat)
                ->postJson(route('secretariat.directory.toggle', $protectedAccount))
                ->assertStatus(403);

            $this->actingAs($secretariat)
                ->deleteJson(route('secretariat.directory.destroy', $protectedAccount))
                ->assertStatus(403);
        }

        // Secretariat gets 403 on Chair verdict, classification, recommendation letter, and certificate routes
        $category = $this->defaultCategory();
        $protocol = Protocol::create([
            'protocol_code' => 'WMSU-REO-2026-5001',
            'researcher_id' => $researcher->researcher->id,
            'research_category_id' => $category->id,
            'project_type' => $category->classification,
            'category_name_snapshot' => $category->name,
            'category_fee_snapshot' => $category->fee,
            'study_title' => 'Chair Boundary Protocol',
            'status' => ProtocolStatus::ReadyForChairDecision,
            'review_type' => ReviewType::Expedited,
        ]);

        $this->actingAs($secretariat)->get(route('chair.desk'))->assertStatus(403);
        $this->actingAs($secretariat)->postJson(route('chair.protocols.classify', $protocol), ['review_type' => 'expedited'])->assertStatus(403);
        $this->actingAs($secretariat)->postJson(route('chair.protocols.verdict', $protocol), ['decision' => 'approved'])->assertStatus(403);
        $this->actingAs($secretariat)->postJson(route('chair.protocols.recommendation_letter', $protocol), [])->assertStatus(403);
        $this->actingAs($secretariat)->postJson(route('chair.protocols.certificate', $protocol), [])->assertStatus(403);
        $this->actingAs($secretariat)->get(route('super_admin.accounts.index'))->assertStatus(403);
    }

    public function test_super_admin_provisioning_and_self_or_last_super_admin_protections(): void
    {
        Mail::fake();

        $superAdmin = $this->createUserWithRole(UserRole::SuperAdmin, [
            'email' => 'primary.superadmin@reo.wmsu.edu.ph',
        ]);

        // Provision admin, chair, reviewer, and second super_admin
        foreach ([
            ['role' => UserRole::Admin->value, 'email' => 'new.admin@reo.wmsu.edu.ph'],
            ['role' => UserRole::Chair->value, 'email' => 'new.chair@reo.wmsu.edu.ph'],
            ['role' => UserRole::Reviewer->value, 'email' => 'new.reviewer@reo.wmsu.edu.ph'],
            ['role' => UserRole::SuperAdmin->value, 'email' => 'second.superadmin@reo.wmsu.edu.ph'],
        ] as $entry) {
            $res = $this->actingAs($superAdmin)->postJson(route('super_admin.accounts.store'), [
                'first_name' => 'Provisioned',
                'last_name' => ucfirst($entry['role']),
                'email' => $entry['email'],
                'role' => $entry['role'],
            ]);
            $res->assertCreated();

            $created = User::where('email', $entry['email'])->firstOrFail();
            $this->assertTrue($created->require_password_change);
            if ($entry['role'] === UserRole::Reviewer->value) {
                $this->assertFalse($created->reviewer->show_researcher_identity);
            }
        }

        Mail::assertSent(AccountProvisionedMail::class, 4);

        // Cannot self-demote
        $this->actingAs($superAdmin)->patchJson(route('super_admin.accounts.update', $superAdmin), [
            'first_name' => $superAdmin->first_name,
            'last_name' => $superAdmin->last_name,
            'email' => $superAdmin->email,
            'role' => UserRole::Admin->value,
        ])->assertStatus(422);
        $this->assertSame(UserRole::SuperAdmin, $superAdmin->fresh()->role);

        // Cannot self-deactivate via update or toggle
        $this->actingAs($superAdmin)->patchJson(route('super_admin.accounts.update', $superAdmin), [
            'first_name' => $superAdmin->first_name,
            'last_name' => $superAdmin->last_name,
            'email' => $superAdmin->email,
            'role' => UserRole::SuperAdmin->value,
            'is_active' => false,
        ])->assertStatus(422);

        $this->actingAs($superAdmin)->postJson(route('super_admin.accounts.toggle', $superAdmin))
            ->assertStatus(422);
        $this->assertTrue($superAdmin->fresh()->is_active);

        // Cannot self-delete
        $this->actingAs($superAdmin)->deleteJson(route('super_admin.accounts.destroy', $superAdmin))
            ->assertStatus(422);

        // Delete the second super admin cleanly while primary remains active
        $secondSuper = User::where('email', 'second.superadmin@reo.wmsu.edu.ph')->firstOrFail();
        $this->actingAs($superAdmin)->deleteJson(route('super_admin.accounts.destroy', $secondSuper))
            ->assertOk();
        $this->assertSoftDeleted('users', ['id' => $secondSuper->id]);

        // Now primary is the LAST active super_admin; even if an inactive/other superadmin tried or self tried, last super_admin cannot be deleted/demoted
        $this->assertSame(
            1,
            User::where('role', UserRole::SuperAdmin->value)->where('is_active', true)->count()
        );
    }
}
