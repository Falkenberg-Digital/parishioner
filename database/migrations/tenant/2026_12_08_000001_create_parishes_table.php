<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The tenant's parishes, the scope of a grant (ADR-0034 item 2); regions follow in phase P1 step 7. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parishes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('short_code', 10)->unique();
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parishes');
    }
};
