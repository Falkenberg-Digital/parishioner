<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The double-booking guard (ADR-0002 item 3, ADR-0054): one row per room or piece of equipment that a
 * confirmed event, a rental or a blocked period occupies, for its whole span in UTC. The unique key
 * `WITHOUT OVERLAPS` refuses a second row of the same resource for an overlapping span. The schema
 * builder cannot express `PERIOD FOR`, so the table is written in SQL. The rows are derived from the
 * bookings and can be rebuilt from them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE booking_slots (
                resource_kind VARCHAR(10) NOT NULL,
                resource_id BIGINT UNSIGNED NOT NULL,
                booking_id BIGINT UNSIGNED NOT NULL,
                starts_at DATETIME NOT NULL,
                ends_at DATETIME NOT NULL,
                PERIOD FOR during (starts_at, ends_at),
                UNIQUE KEY booking_slots_free (resource_kind, resource_id, during WITHOUT OVERLAPS),
                KEY booking_slots_booking (booking_id),
                CONSTRAINT booking_slots_booking_id_foreign FOREIGN KEY (booking_id) REFERENCES bookings (id),
                CONSTRAINT booking_slots_kind CHECK (resource_kind IN ('room', 'equipment'))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_slots');
    }
};
