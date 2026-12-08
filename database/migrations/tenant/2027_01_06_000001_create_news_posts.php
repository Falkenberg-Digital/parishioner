<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * News posts with their publication period, status, fixed position and publication areas, and the
 * files of posts on the tenant's disk (FR-PUB-001 to FR-PUB-014, FR-PUB-028, FR-PUB-043, ADR-0099
 * items 1 to 4, 7, 8 and 12). A bound of the period is kept as the editor gave it, a date and an
 * optional time, and as the instant it stands for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_files', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('stored_name', 80)->unique();
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');
        });
        Schema::create('news_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->text('lead');
            $table->string('author', 100)->nullable();
            $table->foreignId('image_file_id')->nullable()->constrained('post_files')->restrictOnDelete();
            $table->string('image_credit', 200)->nullable();
            $table->date('start_date');
            $table->char('start_time', 5)->nullable();
            $table->date('end_date')->nullable();
            $table->char('end_time', 5)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20);
            $table->unsignedSmallInteger('fixed_position')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');
            $table->unsignedBigInteger('last_changed_by');
            $table->dateTime('last_changed_at');
            $table->index(['status', 'starts_at']);
            $table->index(['status', 'ends_at']);
        });
        Schema::create('news_post_areas', function (Blueprint $table): void {
            $table->foreignId('news_post_id')->constrained('news_posts')->cascadeOnDelete();
            $table->foreignId('publication_area_id')->constrained('publication_areas')->restrictOnDelete();
            $table->primary(['news_post_id', 'publication_area_id']);
            $table->index('publication_area_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_post_areas');
        Schema::dropIfExists('news_posts');
        Schema::dropIfExists('post_files');
    }
};
