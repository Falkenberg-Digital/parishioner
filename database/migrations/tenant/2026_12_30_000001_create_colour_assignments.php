<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The value colours an administrator assigned to the values of a colour-rule attribute, of the
 * booking kinds and of the kinds of calendar day entry (FR-CAL-011, ADR-0088 item 1). The table
 * belongs to the module Lists; a value is kept as the result view keys it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('colour_assignments', function (Blueprint $table): void {
            $table->string('attribute', 64);
            $table->string('value', 64);
            // One of the value colours `--value-1` to `--value-8`.
            $table->unsignedTinyInteger('token');
            $table->primary(['attribute', 'value']);
            $table->unique(['attribute', 'token']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('colour_assignments');
    }
};
