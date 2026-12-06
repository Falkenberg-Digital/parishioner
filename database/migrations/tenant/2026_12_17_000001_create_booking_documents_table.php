<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The documents of bookings (ADR-0053): one row per file, which is stored on the tenant's disk under
 * the random name in `stored_name`. The uploader's file name is data only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->string('audience', 20);
            $table->string('label', 200)->nullable();
            $table->string('file_name', 255);
            $table->string('stored_name', 64)->unique();
            $table->string('type', 10);
            $table->unsignedBigInteger('bytes');
            $table->char('checksum', 64);
            $table->string('checked_by', 50);
            $table->dateTime('checked_at');
            $table->unsignedBigInteger('uploaded_by');
            $table->dateTime('uploaded_at');
            $table->index('booking_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_documents');
    }
};
