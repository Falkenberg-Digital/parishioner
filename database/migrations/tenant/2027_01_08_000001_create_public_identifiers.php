<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The public identifiers of published records (INT-WEB-009, ADR-0100 item 3): a random value per
 * record of a kind, created the first time the record is serialized and kept for its life.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record');
            $table->char('public_id', 20)->unique();
            $table->unique(['kind', 'record']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_identifiers');
    }
};
