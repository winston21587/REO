<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('researchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('affiliation_type', 20)->default('internal')->index(); // internal | external
            $table->foreignId('college_id')->nullable()->constrained('colleges')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('college_name')->nullable();
            $table->string('department_name')->nullable();
            $table->string('program_name')->nullable();
            $table->string('contact_number', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('reviewers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->text('expertise')->nullable();
            $table->string('affiliation')->nullable();
            $table->boolean('show_researcher_identity')->default(false);
            $table->boolean('is_available')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('committee_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('title', 100)->nullable();
            $table->string('position_label', 150)->nullable();
            $table->string('signature_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('committee_members');
        Schema::dropIfExists('reviewers');
        Schema::dropIfExists('researchers');
    }
};
