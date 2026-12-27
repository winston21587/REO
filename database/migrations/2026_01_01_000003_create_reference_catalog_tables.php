<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_categories', function (Blueprint $table) {
            $table->id();
            $table->string('classification', 50)->default('Course Requirement')->index();
            $table->string('name');
            $table->decimal('fee', 10, 2)->default(0.00);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['classification', 'name']);
        });

        Schema::create('document_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('file_type', 32)->default('PDF'); // PDF | Word | Others | PDF,Others
            $table->boolean('is_mandatory')->default(true);
            $table->boolean('is_multiple')->default(false);
            $table->boolean('is_viewable_for_reviewer')->default(true);
            $table->boolean('is_downloadable_for_reviewer')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('downloadable_resources', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('disk', 32)->default('public');
            $table->string('file_path');
            $table->string('file_size', 50)->nullable();
            $table->string('file_extension', 20)->nullable();
            $table->boolean('is_mandatory')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('cms_contents', function (Blueprint $table) {
            $table->id();
            $table->string('section', 64)->index();
            $table->string('key', 120)->unique();
            $table->longText('value')->nullable();
            $table->string('type', 20)->default('text'); // text | image | html
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_contents');
        Schema::dropIfExists('downloadable_resources');
        Schema::dropIfExists('document_requirements');
        Schema::dropIfExists('research_categories');
    }
};
