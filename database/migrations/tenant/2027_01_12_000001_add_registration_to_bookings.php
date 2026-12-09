<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The registration deadline and contact of an event (FR-REG-002, FR-REG-003, ADR-0104 item 2):
 * columns of the booking, filled only while the tenant has the registration module on. The person
 * is referenced without a foreign key, as the organizer is (ADR-0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dateTime('registration_deadline_at')->nullable();
            $table->unsignedBigInteger('registration_person_id')->nullable();
            $table->index('registration_person_id');
            $table->index('registration_deadline_at');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['registration_person_id']);
            $table->dropIndex(['registration_deadline_at']);
            $table->dropColumn(['registration_person_id', 'registration_deadline_at']);
        });
    }
};
