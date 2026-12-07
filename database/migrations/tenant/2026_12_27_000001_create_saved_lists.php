<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Saved lists, and what an account marks of them: its favourites, its main list and its weekly
 * agenda list (FR-LST-019 to FR-LST-031, ADR-0079). All three tables belong to the module Lists;
 * accounts, persons and parishes are referenced without a foreign key, as elsewhere (ADR-0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_lists', function (Blueprint $table): void {
            $table->id();
            // A built-in list is known by its key and has no name, owner or document of its own.
            $table->string('built_in_key', 40)->nullable()->unique();
            $table->unsignedBigInteger('parish_id')->nullable();
            $table->string('name', 100)->nullable()->unique();
            $table->string('description', 200)->nullable();
            $table->foreignId('list_group_id')->nullable()->constrained('list_groups')->nullOnDelete();
            $table->string('visibility', 20);
            $table->unsignedBigInteger('owner_account_id')->nullable();
            $table->json('definition')->nullable();
            $table->boolean('hidden')->default(false);
            $table->dateTime('archived_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->index('owner_account_id');
        });
        Schema::create('list_favourites', function (Blueprint $table): void {
            $table->unsignedBigInteger('account_id');
            $table->foreignId('list_id')->constrained('saved_lists')->cascadeOnDelete();
            $table->primary(['account_id', 'list_id']);
        });
        Schema::create('list_preferences', function (Blueprint $table): void {
            $table->unsignedBigInteger('account_id')->primary();
            $table->foreignId('main_list_id')->nullable()->constrained('saved_lists')->nullOnDelete();
            // The weekly agenda: "all", "main", or "list" with the list beside it.
            $table->string('weekly_agenda', 10)->default('main');
            $table->foreignId('weekly_list_id')->nullable()->constrained('saved_lists')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_preferences');
        Schema::dropIfExists('list_favourites');
        Schema::dropIfExists('saved_lists');
    }
};
