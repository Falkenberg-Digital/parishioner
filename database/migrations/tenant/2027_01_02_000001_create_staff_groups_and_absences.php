<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff groups with their members and keepers, absence types, and absences with their ranges of
 * whole days (FR-ABS-001 to FR-ABS-008, FR-ABS-030, FR-ADM-022, FR-ADM-023, ADR-0093 items 1 to 4).
 * A shipped group or type keeps its key and has no name until it is renamed, so it reads in the
 * reader's language. An absence holds the first and the last day of all its ranges for the overlap
 * queries.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['staff_groups', 'absence_types'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('shipped_key', 40)->nullable()->unique();
                $table->string('name', 100)->nullable();
                $table->unsignedInteger('display_order');
                $table->boolean('active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
            });
        }
        Schema::create('staff_group_members', function (Blueprint $table): void {
            $table->foreignId('staff_group_id')->constrained('staff_groups')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->primary(['staff_group_id', 'person_id']);
            $table->index('person_id');
        });
        Schema::create('staff_group_keepers', function (Blueprint $table): void {
            $table->foreignId('staff_group_id')->constrained('staff_groups')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->primary(['staff_group_id', 'account_id']);
            $table->index('account_id');
        });
        Schema::create('absences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->foreignId('staff_group_id')->constrained('staff_groups')->restrictOnDelete();
            $table->foreignId('absence_type_id')->constrained('absence_types')->restrictOnDelete();
            $table->date('first_day');
            $table->date('last_day');
            // The ranges in order, `first..last` joined by commas, to refuse an exact duplicate (FR-ABS-022).
            $table->string('ranges_key', 500);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->dateTime('recorded_at');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at');
            $table->unique(['person_id', 'staff_group_id', 'absence_type_id', 'ranges_key'], 'absences_duplicate_unique');
            $table->index(['staff_group_id', 'first_day', 'last_day']);
            $table->index(['person_id', 'first_day', 'last_day']);
        });
        Schema::create('absence_ranges', function (Blueprint $table): void {
            $table->foreignId('absence_id')->constrained('absences')->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->date('first_day');
            $table->date('last_day');
            $table->primary(['absence_id', 'position']);
        });
        // What was shipped once: `staff_groups` and `absence_types`. People places them on first use,
        // so that an entry an administrator removed is not shipped again (ADR-0093 item 1).
        Schema::create('absence_shipments', function (Blueprint $table): void {
            $table->string('subject', 40)->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absence_shipments');
        Schema::dropIfExists('absence_ranges');
        Schema::dropIfExists('absences');
        Schema::dropIfExists('staff_group_keepers');
        Schema::dropIfExists('staff_group_members');
        Schema::dropIfExists('absence_types');
        Schema::dropIfExists('staff_groups');
    }
};
