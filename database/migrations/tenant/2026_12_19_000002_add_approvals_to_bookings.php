<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The room approval and the equipment approval of a booking, and their history (ADR-0056 items 2
 * and 4). The history is append-only: the Scheduling module inserts rows and never changes or
 * removes one. A stored booking starts `not_approved` in a group that needs approval and
 * `not_required` otherwise; a blocked period never needs approval. Accounts are referenced without a
 * foreign key, as on the booking (ADR-0050).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('room_approval', 40)->default('not_required');
            $table->unsignedBigInteger('room_approval_by')->nullable();
            $table->dateTime('room_approval_at')->nullable();
            $table->string('equipment_approval', 40)->default('not_required');
            $table->unsignedBigInteger('equipment_approval_by')->nullable();
            $table->dateTime('equipment_approval_at')->nullable();
        });

        Schema::create('booking_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->string('approval_group', 20);
            $table->string('state', 40);
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->dateTime('recorded_at');
            $table->string('cause', 20);
            $table->string('changed', 100)->nullable();
            $table->index(['booking_id', 'id']);
        });

        foreach ([['room', 'booking_rooms', 'rooms', 'room_id'], ['equipment', 'booking_equipment', 'equipment', 'equipment_id']] as [$group, $links, $resources, $column]) {
            DB::statement(<<<SQL
                UPDATE bookings SET {$group}_approval = 'not_approved'
                WHERE kind <> 'blocked_period' AND EXISTS (
                    SELECT 1 FROM {$links} JOIN {$resources} ON {$resources}.id = {$links}.{$column}
                    WHERE {$links}.booking_id = bookings.id AND {$resources}.approval_required = 1
                )
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_approvals');
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn(['room_approval', 'room_approval_by', 'room_approval_at', 'equipment_approval', 'equipment_approval_by', 'equipment_approval_at']);
        });
    }
};
