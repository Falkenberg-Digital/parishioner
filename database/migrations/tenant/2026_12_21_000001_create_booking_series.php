<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring series (ADR-0058): the rule and who generated it, every date of its list with its
 * outcome, and on each occurrence its series and the date the list gave it (items 6, 8 and 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_series', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('origin_booking_id')->constrained('bookings')->restrictOnDelete();
            $table->unsignedSmallInteger('interval_days');
            $table->date('last_date');
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');
            $table->dateTime('generated_at');
        });
        Schema::create('booking_series_dates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('series_id')->constrained('booking_series')->restrictOnDelete();
            $table->date('planned_date');
            $table->unsignedSmallInteger('position');
            $table->string('outcome', 20);
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->json('details')->nullable();
            $table->dateTime('recorded_at');
            $table->unique(['series_id', 'planned_date']);
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->foreignId('series_id')->nullable()->constrained('booking_series')->restrictOnDelete();
            $table->date('series_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('series_id');
            $table->dropColumn('series_date');
        });
        Schema::dropIfExists('booking_series_dates');
        Schema::dropIfExists('booking_series');
    }
};
