<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The people and tasks of an event and the publication flags of a booking (ADR-0052): contributors,
 * role assignments and services in tables of their own, roles and services in the order they were
 * given. People are referenced without a foreign key, as the organizer is (ADR-0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->boolean('publish_website')->default(false);
            $table->boolean('publish_local_press')->default(false);
            $table->boolean('publish_notice_board')->default(false);
        });

        Schema::create('booking_contributors', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->unsignedBigInteger('person_id');
            $table->primary(['booking_id', 'person_id']);
            $table->index('person_id');
        });

        Schema::create('booking_roles', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->primary(['booking_id', 'position']);
            $table->unique(['booking_id', 'role_id', 'person_id']);
            $table->index('person_id');
        });

        Schema::create('booking_services', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->text('note')->nullable();
            $table->primary(['booking_id', 'position']);
            $table->index('person_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_services');
        Schema::dropIfExists('booking_roles');
        Schema::dropIfExists('booking_contributors');
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn(['publish_website', 'publish_local_press', 'publish_notice_board']);
        });
    }
};
