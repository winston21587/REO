<?php

namespace Tests\Concerns;

use App\Enums\UserRole;
use App\Models\College;
use App\Models\CommitteeMember;
use App\Models\Department;
use App\Models\DocumentRequirement;
use App\Models\Program;
use App\Models\ResearchCategory;
use App\Models\Researcher;
use App\Models\Reviewer;
use App\Models\User;
use Database\Seeders\AcademicStructureSeeder;
use Database\Seeders\CmsContentSeeder;
use Database\Seeders\DocumentRequirementSeeder;
use Database\Seeders\OfficeScheduleSeeder;
use Database\Seeders\ResearchCategorySeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

trait CreatesReoFixtures
{
    protected function bootPrivateStorage(): void
    {
        config([
            'reo.uploads.disk' => 'private',
            'filesystems.protocol_disk' => 'private',
        ]);

        Storage::fake('private');
    }

    protected function seedCoreLookupData(): void
    {
        $this->seed([
            AcademicStructureSeeder::class,
            ResearchCategorySeeder::class,
            DocumentRequirementSeeder::class,
            CmsContentSeeder::class,
            OfficeScheduleSeeder::class,
        ]);
    }

    protected function createUserWithRole(
        UserRole $role,
        array $attributes = [],
        array $profileAttributes = [],
    ): User {
        $password = $attributes['plain_password'] ?? 'Password123!';
        unset($attributes['plain_password']);

        $user = User::create(array_merge([
            'first_name' => $role->label(),
            'middle_name' => null,
            'last_name' => 'Account_' . fake()->unique()->numerify('####'),
            'email' => fake()->unique()->safeEmail(),
            'password' => Hash::make($password),
            'role' => $role,
            'is_active' => true,
            'require_password_change' => false,
            'email_verified_at' => now(),
            'email_preferences' => [
                'enabled' => true,
                'workflow_updates' => true,
                'appointments' => true,
                'meetings' => true,
            ],
        ], $attributes));

        if ($role === UserRole::Researcher) {
            $college = College::first();
            $dept = $college ? Department::where('college_id', $college->id)->first() : null;
            $program = $dept ? Program::where('department_id', $dept->id)->first() : null;

            Researcher::create(array_merge([
                'user_id' => $user->id,
                'affiliation_type' => 'internal',
                'college_id' => $college?->id,
                'department_id' => $dept?->id,
                'program_id' => $program?->id,
                'college_name' => $college?->name ?? 'College of Computing Studies',
                'department_name' => $dept?->name ?? 'Department of Computer Science',
                'program_name' => $program?->name ?? 'Bachelor of Science in Computer Science',
                'contact_number' => '09171234567',
            ], $profileAttributes));
        } elseif ($role === UserRole::Reviewer) {
            Reviewer::create(array_merge([
                'user_id' => $user->id,
                'expertise' => 'Biomedical Ethics, Public Health, Social Sciences',
                'affiliation' => 'WMSU College of Nursing',
                'show_researcher_identity' => false,
                'is_available' => true,
            ], $profileAttributes));
        } else {
            CommitteeMember::create(array_merge([
                'user_id' => $user->id,
                'title' => $role === UserRole::Chair ? 'Dr.' : 'Ms.',
                'position_label' => $role->label(),
            ], $profileAttributes));
        }

        return $user->fresh(['researcher', 'reviewer', 'committeeMember']);
    }

    /**
     * Build valid binary PDF bytes that pass both finfo(FILEINFO_MIME_TYPE) and %PDF- magic byte checks.
     */
    protected function makeValidPdfBytes(int $minBytes = 0, string $label = 'WMSU REO Test PDF'): string
    {
        $body = "%PDF-1.4\n";
        $body .= "% {$label}\n";

        if ($minBytes > 0) {
            $padLen = max(0, $minBytes - 350);
            if ($padLen > 0) {
                $body .= '% ' . str_repeat('A', $padLen) . "\n";
            }
        }

        $body .= "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $body .= "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $body .= "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >>\nendobj\n";
        $body .= "xref\n0 4\n0000000000 65535 f \n0000000010 00000 n \n0000000060 00000 n \n0000000117 00000 n \n";
        $body .= "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF\n";

        return $body;
    }

    /**
     * Build valid binary DOCX (Office Open XML ZIP) bytes that pass finfo + PK\x03\x04 magic byte checks.
     */
    protected function makeValidDocxBytes(string $text = 'WMSU REO Test Assessment Form'): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'reo_docx_');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body><w:p><w:r><w:t>' . htmlspecialchars($text, ENT_XML1, 'UTF-8') . '</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();

        $bytes = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bytes;
    }

    /**
     * Perform a complete resumable chunked upload via the public HTTP API endpoints.
     *
     * @return array<string, mixed>
     */
    protected function stageFileViaHttp(
        User $user,
        string $filename,
        string $bytes,
        ?int $requirementId = null,
        ?int $protocolId = null,
        ?string $roleScope = null,
        ?string $slotLabel = null,
    ): array {
        $payload = array_filter([
            'original_filename' => $filename,
            'size_bytes' => strlen($bytes),
            'document_requirement_id' => $requirementId,
            'protocol_id' => $protocolId,
            'role_scope' => $roleScope,
            'slot_label' => $slotLabel,
        ], static fn ($v) => $v !== null);

        $initRes = $this->actingAs($user)->postJson(route('api.uploads.init'), $payload);
        $initRes->assertCreated();

        $token = (string) $initRes->json('token');
        $chunkSize = (int) $initRes->json('chunk_size');
        $totalChunks = (int) $initRes->json('total_chunks');

        for ($i = 0; $i < $totalChunks; $i++) {
            $slice = substr($bytes, $i * $chunkSize, $chunkSize);
            $chunkRes = $this->actingAs($user)->call(
                'PUT',
                route('api.uploads.chunk', ['token' => $token, 'index' => $i]),
                [],
                [],
                [],
                [
                    'CONTENT_TYPE' => 'application/octet-stream',
                    'HTTP_ACCEPT' => 'application/json',
                ],
                $slice,
            );
            $chunkRes->assertOk();
        }

        $completeRes = $this->actingAs($user)->postJson(route('api.uploads.complete', ['token' => $token]), [
            'sha256' => hash('sha256', $bytes),
        ]);
        $completeRes->assertOk();

        return $completeRes->json();
    }

    /**
     * Stage every mandatory active DocumentRequirement (plus optional OR) for a researcher submission.
     *
     * @return list<array{token: string, document_requirement_id: int}>
     */
    protected function stageMandatoryRequirementsForResearcher(User $researcher, bool $includeOr = true): array
    {
        $entries = [];
        $mandatory = DocumentRequirement::active()->where('is_mandatory', true)->orderBy('sort_order')->get();

        foreach ($mandatory as $req) {
            $allowed = $req->allowedExtensions();
            $isWord = in_array('docx', $allowed, true) && ! in_array('pdf', $allowed, true);
            $ext = $isWord ? 'docx' : 'pdf';
            $bytes = $isWord
                ? $this->makeValidDocxBytes("REO {$req->name}")
                : $this->makeValidPdfBytes(0, "REO {$req->name}");

            $completed = $this->stageFileViaHttp(
                user: $researcher,
                filename: "{$req->slug}.{$ext}",
                bytes: $bytes,
                requirementId: $req->id,
            );

            $entries[] = [
                'token' => $completed['token'],
                'document_requirement_id' => $req->id,
            ];
        }

        if ($includeOr) {
            $orReq = DocumentRequirement::where('slug', 'official-receipt')->first();
            if ($orReq) {
                $completedOr = $this->stageFileViaHttp(
                    user: $researcher,
                    filename: 'official-receipt.pdf',
                    bytes: $this->makeValidPdfBytes(0, 'Official Receipt'),
                    requirementId: $orReq->id,
                    roleScope: 'official_receipt',
                );

                $entries[] = [
                    'token' => $completedOr['token'],
                    'document_requirement_id' => $orReq->id,
                    'role_scope' => 'official_receipt',
                ];
            }
        }

        return $entries;
    }

    protected function defaultCategory(): ResearchCategory
    {
        return ResearchCategory::where('classification', 'Course Requirement')
            ->orderBy('fee')
            ->firstOrFail();
    }
}
