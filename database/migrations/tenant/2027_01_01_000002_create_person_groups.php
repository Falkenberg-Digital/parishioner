<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The person groups of the directory, their members and the template a new parish receives
 * (FR-DIR-009 to FR-DIR-015, FR-ADM-024, ADR-0092 item 3). A group without a parish belongs to the
 * whole tenant. A shipped group or template entry keeps its key and has no name until it is renamed,
 * so it reads in the reader's language.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('person_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('person_groups')->restrictOnDelete();
            $table->foreignId('parish_id')->nullable()->constrained('parishes')->restrictOnDelete();
            $table->string('shipped_key', 40)->nullable();
            $table->string('name', 100)->nullable();
            $table->unsignedInteger('display_order');
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
        Schema::create('person_group_members', function (Blueprint $table): void {
            $table->foreignId('person_group_id')->constrained('person_groups')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->primary(['person_group_id', 'person_id']);
            $table->index('person_id');
        });
        Schema::create('person_group_template', function (Blueprint $table): void {
            $table->id();
            $table->string('shipped_key', 40)->nullable();
            $table->string('name', 100)->nullable();
            $table->unsignedInteger('display_order');
        });
        // What was shipped once: `tenant` for the groups of the whole tenant, `template` for the
        // template, `parish:<id>` for a parish's groups. People places them on first use, so that a
        // group an administrator removed is not shipped again.
        Schema::create('person_group_shipments', function (Blueprint $table): void {
            $table->string('subject', 40)->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_group_shipments');
        Schema::dropIfExists('person_group_template');
        Schema::dropIfExists('person_group_members');
        Schema::dropIfExists('person_groups');
    }
};
