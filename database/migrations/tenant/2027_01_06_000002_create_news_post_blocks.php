<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The content blocks of news posts and the images of gallery blocks (FR-PUB-019 to FR-PUB-027,
 * ADR-0099 items 9 to 11). A block keeps only the columns of its own type; its position runs from 1
 * without a gap within its post, and so does an image's within its gallery.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_post_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('news_post_id')->constrained('news_posts')->cascadeOnDelete();
            $table->integer('position');
            $table->string('type', 20);
            $table->mediumText('text')->nullable();
            $table->foreignId('file_id')->nullable()->constrained('post_files')->restrictOnDelete();
            $table->string('credit', 200)->nullable();
            $table->string('placement', 10)->nullable();
            $table->string('label', 200)->nullable();
            $table->string('video_platform', 10)->nullable();
            $table->string('video_id', 40)->nullable();
            $table->string('map_address', 300)->nullable();
            $table->decimal('map_latitude', 9, 6)->nullable();
            $table->decimal('map_longitude', 9, 6)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');
            $table->unique(['news_post_id', 'position']);
        });
        Schema::create('news_post_gallery_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('block_id')->constrained('news_post_blocks')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('file_id')->constrained('post_files')->restrictOnDelete();
            $table->string('credit', 200);
            $table->unique(['block_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_post_gallery_images');
        Schema::dropIfExists('news_post_blocks');
    }
};
