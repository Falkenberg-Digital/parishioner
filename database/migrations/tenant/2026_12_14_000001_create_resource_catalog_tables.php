<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The resource catalog of the Scheduling module (ADR-0047): buildings, room groups with the one
 * equipment group (created by the catalog when first needed), rooms, equipment and room couplings. Nothing here is ever deleted except a
 * coupling (ADR-0047 item 9), so the foreign keys restrict.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parish_id')->constrained('parishes')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('site', 100);
            $table->char('colour', 7)->nullable();
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('room_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            // `equipment` on the one equipment group, empty on every other: at most one exists (ADR-0047 item 5).
            $table->string('only_one', 20)->nullable()->unique();
            $table->string('name', 100)->nullable();
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->restrictOnDelete();
            $table->foreignId('room_group_id')->constrained('room_groups')->restrictOnDelete();
            $table->string('short_code', 20)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('buffer_days_before')->default(0);
            $table->unsignedSmallInteger('buffer_days_after')->default(0);
            $table->char('colour', 7)->nullable();
            $table->boolean('approval_required')->default(false);
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('equipment', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->nullable()->constrained('rooms')->restrictOnDelete();
            $table->string('name', 100);
            $table->char('colour', 7)->nullable();
            $table->boolean('approval_required')->default(false);
            $table->unsignedInteger('display_order')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('room_couplings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blocking_room_id')->constrained('rooms')->restrictOnDelete();
            $table->foreignId('blocked_room_id')->constrained('rooms')->restrictOnDelete();
            $table->string('reason', 200)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->unique(['blocking_room_id', 'blocked_room_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_couplings');
        Schema::dropIfExists('equipment');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('room_groups');
        Schema::dropIfExists('buildings');
    }
};
