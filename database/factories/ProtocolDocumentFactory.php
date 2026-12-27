<?php

namespace Database\Factories;

use App\Enums\DocumentScope;
use App\Models\Protocol;
use App\Models\ProtocolDocument;
use App\Models\ProtocolRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProtocolDocument>
 */
class ProtocolDocumentFactory extends Factory
{
    public function definition(): array
    {
        $uuid = (string) Str::uuid();

        return [
            'protocol_id' => Protocol::factory(),
            'revision_id' => ProtocolRevision::factory(),
            'document_requirement_id' => null,
            'slot_label_snapshot' => 'Research Protocol',
            'role_scope' => DocumentScope::ResearcherSubmission,
            'version' => 1,
            'supersedes_document_id' => null,
            'is_current' => true,
            'disk' => 'private',
            'storage_key' => "protocols/1/{$uuid}.pdf",
            'original_filename' => 'research-protocol.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => 102400,
            'sha256' => hash('sha256', $uuid),
            'uploaded_by' => User::factory(),
            'is_visible_to_researcher' => true,
        ];
    }

    public function reviewerEvaluation(): static
    {
        return $this->state(fn () => [
            'role_scope' => DocumentScope::ReviewerEvaluation,
            'slot_label_snapshot' => 'Reviewer Evaluation Sheet',
            'is_visible_to_researcher' => false,
        ]);
    }
}
