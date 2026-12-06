<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The booking record of the Scheduling module (ADR-0050): events, rentals and blocked periods in one
 * table, their parishes, rooms and equipment in link tables. Rows are never removed; an erroneous
 * entry is marked deleted. Accounts and people are referenced without a foreign key, because either
 * may be removed while the booking keeps its history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->string('title', 200);
            $table->string('short_title', 60)->nullable();
            $table->string('topic', 100)->nullable();
            $table->text('description')->nullable();
            $table->text('internal_remarks')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status', 20)->nullable();
            $table->unsignedBigInteger('organizer_person_id')->nullable();
            $table->boolean('contact_internal_only')->default(false);
            $table->string('rental_status', 30)->nullable();
            $table->string('external_party_name', 200)->nullable();
            $table->string('external_party_contact', 500)->nullable();
            $table->string('block_reason', 20)->nullable();
            $table->string('block_note', 500)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->dateTime('created_at');
            $table->unsignedBigInteger('last_changed_by');
            $table->dateTime('last_changed_at');
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->dateTime('deleted_at')->nullable();
            $table->index(['starts_at', 'id']);
            $table->index('organizer_person_id');
        });

        Schema::create('booking_parishes', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('parish_id')->constrained('parishes')->restrictOnDelete();
            $table->primary(['booking_id', 'parish_id']);
        });

        Schema::create('booking_rooms', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('room_id')->constrained('rooms')->restrictOnDelete();
            $table->primary(['booking_id', 'room_id']);
        });

        Schema::create('booking_equipment', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->restrictOnDelete();
            $table->primary(['booking_id', 'equipment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_equipment');
        Schema::dropIfExists('booking_rooms');
        Schema::dropIfExists('booking_parishes');
        Schema::dropIfExists('bookings');
    }
};
