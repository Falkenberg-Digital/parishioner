<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Regions, named groups of the tenant's parishes; a parish is in at most one (ADR-0039). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regions', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
        Schema::table('parishes', function (Blueprint $table): void {
            $table->foreignId('region_id')->nullable()->after('short_code')->constrained('regions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('parishes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('region_id');
        });
        Schema::dropIfExists('regions');
    }
};
