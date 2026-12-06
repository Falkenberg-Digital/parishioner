<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The trace of conflicts between two saved bookings, from detection to resolution, and the resolved
 * conflicts an approval refers to (FR-BKG-035, ADR-0069). `open_key` names the pair, the type and
 * the resources while the conflict is open, so that one conflict is open once; a resolved record
 * has none. A record holds ids and instants only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_conflicts', function (Blueprint $table): void {
            $table->id();
            $table->string('open_key', 120)->nullable()->unique();
            $table->string('type', 20);
            $table->string('resource_kind', 20);
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('other_booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->unsignedBigInteger('resource_id');
            $table->unsignedBigInteger('other_resource_id');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('detected_at');
            $table->unsignedBigInteger('detected_by');
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->unsignedBigInteger('resolved_through')->nullable();
            $table->string('resolution', 30)->nullable();
            $table->index(['other_booking_id']);
            $table->index(['resolved_at']);
        });
        Schema::create('booking_approval_conflicts', function (Blueprint $table): void {
            $table->foreignId('approval_id')->constrained('booking_approvals')->cascadeOnDelete();
            $table->foreignId('conflict_id')->constrained('booking_conflicts')->cascadeOnDelete();
            $table->primary(['approval_id', 'conflict_id']);
            $table->index('conflict_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_approval_conflicts');
        Schema::dropIfExists('booking_conflicts');
    }
};
