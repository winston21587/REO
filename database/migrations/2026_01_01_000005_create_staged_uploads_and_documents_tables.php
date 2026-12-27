<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staged_uploads', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('protocol_id')->nullable()->constrained('protocols')->nullOnDelete();
            $table->foreignId('document_requirement_id')->nullable()->constrained('document_requirements')->nullOnDelete();
            $table->string('slot_label', 150);
            $table->string('role_scope', 40)->default('researcher_submission');
            $table->string('disk', 32)->default('private');
            $table->string('storage_key', 500);
            $table->string('upload_mode', 32)->default('chunked'); // chunked | presigned_put
            $table->string('multipart_upload_id')->nullable();
            $table->string('original_filename');
            $table->string('mime_type', 150);
            $table->string('extension', 20);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('total_chunks')->default(1);
            $table->json('uploaded_chunks')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('status', 24)->default('pending')->index(); // pending | completed | committed | cancelled | expired
            $table->timestamp('expires_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::create('protocol_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_id')->constrained('protocols')->cascadeOnDelete();
            $table->foreignId('revision_id')->constrained('protocol_revisions')->cascadeOnDelete();
            $table->foreignId('document_requirement_id')->nullable()->constrained('document_requirements')->nullOnDelete();
            $table->string('slot_label_snapshot', 150);
            $table->string('role_scope', 40)->default('researcher_submission');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('supersedes_document_id')->nullable()->constrained('protocol_documents')->nullOnDelete();
            $table->boolean('is_current')->default(true);
            $table->string('disk', 32)->default('private');
            $table->string('storage_key', 500);
            $table->string('original_filename');
            $table->string('mime_type', 150);
            $table->string('extension', 20);
            $table->unsignedBigInteger('size_bytes');
            $table->string('sha256', 64)->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->boolean('is_visible_to_researcher')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['protocol_id', 'is_current', 'role_scope'], 'idx_docs_protocol_current_scope');
            $table->index(['protocol_id', 'revision_id'], 'idx_docs_protocol_revision');
            $table->index(['protocol_id', 'document_requirement_id', 'is_current'], 'idx_docs_protocol_req_current');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_documents');
        Schema::dropIfExists('staged_uploads');
    }
};
