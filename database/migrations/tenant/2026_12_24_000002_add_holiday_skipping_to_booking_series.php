<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which holidays a series rule skips (FR-SER-007, ADR-0067 item 3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_series', function (Blueprint $table): void {
            $table->boolean('skip_public_holidays')->default(false);
            $table->boolean('skip_school_holidays')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('booking_series', function (Blueprint $table): void {
            $table->dropColumn(['skip_public_holidays', 'skip_school_holidays']);
        });
    }
};
