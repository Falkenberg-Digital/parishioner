<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar day entries of the tenant (ADR-0067 item 1): public holidays and school holidays, one
 * local date each, optionally scoped to a parish. An entry refers to no booking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_day_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 30);
            $table->date('day');
            $table->string('label', 100);
            $table->string('colour', 7)->nullable();
            $table->foreignId('parish_id')->nullable()->constrained('parishes')->restrictOnDelete();
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');
            $table->unsignedBigInteger('last_changed_by');
            $table->dateTime('last_changed_at');
            $table->index(['day', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_day_entries');
    }
};
