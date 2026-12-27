<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('protocol_id')->constrained('protocols')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('scheduled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stage', 64); // Hardcopy Drop-off | Certificate Pickup | Revision Consultation
            $table->dateTime('appointment_date');
            $table->string('status', 24)->default('scheduled'); // scheduled | completed | cancelled | rescheduled
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['protocol_id', 'stage']);
            $table->index(['user_id', 'appointment_date']);
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('type', 32)->default('Regular'); // Regular | Special
            $table->dateTime('meeting_date')->index();
            $table->string('venue')->nullable();
            $table->string('status', 24)->default('Scheduled'); // Scheduled | Completed | Cancelled
            $table->string('agenda_status', 24)->default('Draft'); // Draft | Provisional | Final
            $table->longText('minutes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('meeting_agenda_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('protocol_id')->nullable()->constrained('protocols')->nullOnDelete();
            $table->string('section', 100);
            $table->text('content');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['meeting_id', 'sort_order']);
            $table->index('protocol_id');
        });

        Schema::create('meeting_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('reviewer'); // reviewer | chair | secretariat | consultant
            $table->string('status', 24)->default('Invited'); // Invited | Confirmed | Regrets | Attended
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id']);
            $table->index(['meeting_id', 'status']);
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('protocol_id')->nullable()->constrained('protocols')->cascadeOnDelete();
            $table->string('title');
            $table->text('message');
            $table->string('type', 32)->default('info');
            $table->string('action_url', 500)->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_read', 'created_at'], 'idx_notifications_user_unread');
        });

        Schema::create('submission_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('researcher_id')->constrained('researchers')->cascadeOnDelete();
            $table->string('status', 24); // completed | failed | blocked
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['researcher_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_attempts');
        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('meeting_attendees');
        Schema::dropIfExists('meeting_agenda_items');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('appointments');
    }
};
