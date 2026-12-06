<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Publication areas as a catalog of the tenant, one level of sub-areas deep, and the areas of a
 * booking (FR-EVT-021, FR-ADM-018, ADR-0063). No area is shipped yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publication_areas', function (Blueprint $table): void {
            $table->id();
            $table->string('default_key', 40)->nullable()->unique();
            $table->string('name', 100)->nullable();
            $table->string('layer', 20);
            $table->foreignId('parent_id')->nullable()->constrained('publication_areas')->restrictOnDelete();
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
        Schema::create('booking_publication_areas', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('publication_area_id')->constrained('publication_areas')->restrictOnDelete();
            $table->primary(['booking_id', 'publication_area_id']);
            $table->index('publication_area_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_publication_areas');
        Schema::dropIfExists('publication_areas');
    }
};
