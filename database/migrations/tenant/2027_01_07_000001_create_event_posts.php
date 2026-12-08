<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Event posts: the link of a news post to the booking it announces, at most one per booking, and
 * the modes its period is derived from (FR-PUB-034 to FR-PUB-042, ADR-0099 item 13). The derived
 * period itself is stored on the news post like that of any post. An empty title or lead of the post
 * stands for the booking's.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_posts', function (Blueprint $table): void {
            $table->foreignId('news_post_id')->primary()->constrained('news_posts')->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->cascadeOnDelete();
            $table->string('start_mode', 20);
            $table->date('start_date')->nullable();
            $table->char('start_time', 5)->nullable();
            $table->smallInteger('start_offset_days')->default(0);
            $table->string('end_mode', 25);
            $table->date('end_date')->nullable();
            $table->char('end_time', 5)->nullable();
            $table->dateTime('first_finished_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_posts');
    }
};
