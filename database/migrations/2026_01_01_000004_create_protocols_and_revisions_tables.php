<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('protocols', function (Blueprint $table) {
            $table->id();
            $table->string('protocol_code', 64)->unique()->nullable();
            $table->string('reoc_code', 64)->unique()->nullable();
            $table->foreignId('researcher_id')->constrained('researchers')->cascadeOnDelete();
            $table->foreignId('research_category_id')->nullable()->constrained('research_categories')->nullOnDelete();
            $table->string('project_type', 64); // Funded Research | Course Requirement | Other
            $table->string('category_name_snapshot');
            $table->decimal('category_fee_snapshot', 10, 2)->default(0.00);
            $table->string('research_type', 100)->nullable();
            $table->string('study_title', 500);
            $table->string('adviser_name')->nullable();

            // Canonical 14-state machine & review classification
            $table->string('status', 40)->default('pending_intake')->index();
            $table->string('review_type', 32)->default('unassigned')->index();

            // AI assistance fields
            $table->string('ai_suggested_review_type', 32)->nullable();
            $table->decimal('ai_confidence', 5, 2)->nullable();
            $table->text('ai_reasoning')->nullable();

            // Official Receipt (OR) verification
            $table->string('or_number', 100)->nullable();
            $table->string('or_status', 24)->default('unsubmitted')->index();
            $table->text('or_rejection_remarks')->nullable();
            $table->foreignId('or_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('or_verified_at')->nullable();

            // Curriculum Vitae (CV) classification verification
            $table->string('cv_status', 24)->default('pending')->index(); // pending | valid | invalid
            $table->text('cv_remarks')->nullable();

            // Hardcopy tracking
            $table->timestamp('hardcopy_received_at')->nullable();
            $table->foreignId('hardcopy_received_by')->nullable()->constrained('users')->nullOnDelete();

            // Chair Signatory verdict & clearance metadata
            $table->string('chair_decision', 40)->nullable(); // approved | modifications_required | disapproved
            $table->longText('chair_synthesis_notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            // Revision round counter & idempotency guard
            $table->unsignedInteger('current_revision_round')->default(0);
            $table->string('idempotency_key', 100)->unique()->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['researcher_id', 'status']);
            $table->index(['review_type', 'status']);
            $table->index(['or_status', 'created_at']);
        });

        Schema::create('protocol_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_id')->constrained('protocols')->cascadeOnDelete();
            $table->unsignedInteger('round_number')->default(0);
            $table->string('status', 24)->default('draft'); // draft | submitted | screened | under_review | closed
            $table->text('researcher_notes')->nullable();
            $table->text('secretariat_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('screened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('screened_at')->nullable();
            $table->timestamps();

            $table->unique(['protocol_id', 'round_number']);
            $table->index(['protocol_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('protocol_revisions');
        Schema::dropIfExists('protocols');
    }
};
