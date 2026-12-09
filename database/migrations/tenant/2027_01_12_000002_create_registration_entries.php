<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The registration requests of events (FR-REG-007, FR-REG-008, ADR-0104 item 5): who registered, the
 * contact details given, the status and when and by whom the request was recorded. The status is
 * one of four values; the person is referenced without a foreign key, as on a booking (ADR-0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('contact_name', 200);
            $table->string('contact_email', 254)->nullable();
            $table->string('contact_phone', 50)->nullable();
            $table->string('status', 20);
            $table->dateTime('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->dateTime('status_changed_at')->nullable();
            $table->foreignId('status_changed_by')->nullable()->constrained('accounts')->nullOnDelete();
            $table->index(['booking_id', 'recorded_at']);
        });
        DB::statement("ALTER TABLE registration_entries ADD CONSTRAINT registration_entries_status CHECK (status IN ('requested', 'confirmed', 'cancelled', 'waitlisted'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_entries');
    }
};
