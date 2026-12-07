<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a tenant changed of the shipped criteria catalog, and its list groups (FR-ADM-019,
 * FR-ADM-020, ADR-0076 items 7 and 10). Both belong to the module Lists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('list_criteria', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 60)->unique();
            $table->boolean('active')->default(true);
            // The narrowed operators and kinds; null means as shipped.
            $table->json('operators')->nullable();
            $table->json('kinds')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
        Schema::create('list_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('default_key', 40)->nullable()->unique();
            $table->string('name', 100)->nullable();
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_groups');
        Schema::dropIfExists('list_criteria');
    }
};
