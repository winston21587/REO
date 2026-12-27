<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocol_reviewer_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_id')->constrained('protocols')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedInteger('revision_round')->default(0);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('blind_slot_number')->default(1);
            $table->string('status', 24)->default('assigned')->index(); // assigned | in_progress | completed
            $table->string('decision', 40)->nullable(); // approved | minor_modifications | major_modifications | disapproved
            $table->longText('summary_remarks')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['protocol_id', 'reviewer_id'], 'uq_protocol_reviewer');
            $table->index(['reviewer_id', 'status']);
        });

        Schema::create('reviewer_document_remarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_document_id')->constrained('protocol_documents')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->text('remarks');
            $table->boolean('action_required')->default(false);
            $table->timestamps();

            $table->unique(['protocol_document_id', 'reviewer_id'], 'uq_doc_reviewer_remark');
        });

        Schema::create('protocol_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_id')->constrained('protocols')->cascadeOnDelete();
            $table->foreignId('revision_id')->nullable()->constrained('protocol_revisions')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('author_role', 32);
            $table->string('category', 40)->default('general');
            $table->longText('message');
            $table->json('missing_requirement_ids')->nullable();
            $table->boolean('is_visible_to_researcher')->default(true);
            $table->timestamps();

            $table->index(['protocol_id', 'created_at']);
        });

        Schema::create('protocol_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_id')->nullable()->constrained('protocols')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100)->index();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->text('description');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['protocol_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_audit_logs');
        Schema::dropIfExists('protocol_feedbacks');
        Schema::dropIfExists('reviewer_document_remarks');
        Schema::dropIfExists('protocol_reviewer_assignments');
    }
};
