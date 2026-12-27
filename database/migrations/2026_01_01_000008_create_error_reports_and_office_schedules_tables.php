<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 32)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_role', 32)->nullable();
            $table->string('status', 24)->default('open')->index(); // open | acknowledged | resolved
            $table->unsignedSmallInteger('http_status')->default(500);
            $table->text('url');
            $table->string('method', 16)->default('GET');
            $table->string('route_name')->nullable();
            $table->string('exception_class')->nullable();
            $table->text('error_message');
            $table->longText('stack_trace')->nullable();
            $table->text('user_notes')->nullable();
            $table->text('user_agent')->nullable();
            $table->json('context')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('http_status');
            $table->index('user_id');
        });

        Schema::create('office_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('day_range');
            $table->string('activity_title');
            $table->string('activity_type', 32)->default('submission'); // submission | revision | claiming | other
            $table->string('time_window');
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('office_schedules');
        Schema::dropIfExists('error_reports');
    }
};
