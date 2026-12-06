<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Block reasons and rental statuses become catalogs of the tenant like roles and services (ADR-0057
 * items 3 and 4), and a rental may name its renter as a person of the directory (item 6). The shipped
 * entries are written here, so that every stored booking keeps its reason or status by its key.
 */
return new class extends Migration
{
    /** @var array<string, array{string, string, list<string>}> table, booking column, shipped keys */
    private const array CATALOGS = [
        'block_reason' => ['block_reasons', 'block_reason', ['renovation', 'cleaning', 'repair', 'other']],
        'rental_status' => ['rental_statuses', 'rental_status', ['requested', 'confirmed', 'released_for_invoicing', 'cancelled']],
    ];

    public function up(): void
    {
        $now = now()->utc()->format('Y-m-d H:i:s');
        foreach (self::CATALOGS as [$table, $column, $keys]) {
            Schema::create($table, function (Blueprint $table): void {
                $table->id();
                $table->string('default_key', 40)->nullable()->unique();
                $table->string('name', 100)->nullable();
                $table->unsignedInteger('display_order')->nullable();
                $table->boolean('active')->default(true);
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
            });
            foreach ($keys as $position => $key) {
                DB::table($table)->insert(['default_key' => $key, 'display_order' => $position + 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
            Schema::table('bookings', function (Blueprint $bookings) use ($table, $column): void {
                $bookings->foreignId("{$column}_id")->nullable()->constrained($table)->restrictOnDelete();
            });
            DB::statement("UPDATE bookings JOIN {$table} ON {$table}.default_key = bookings.{$column} SET bookings.{$column}_id = {$table}.id");
            Schema::table('bookings', function (Blueprint $bookings) use ($column): void {
                $bookings->dropColumn($column);
            });
        }
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedBigInteger('renter_person_id')->nullable();
            $table->index('renter_person_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['renter_person_id']);
            $table->dropColumn('renter_person_id');
        });
        foreach (self::CATALOGS as [$table, $column, $keys]) {
            Schema::table('bookings', function (Blueprint $bookings) use ($column): void {
                $bookings->string($column, 30)->nullable();
            });
            DB::statement("UPDATE bookings JOIN {$table} ON {$table}.id = bookings.{$column}_id SET bookings.{$column} = COALESCE({$table}.default_key, '{$keys[0]}')");
            Schema::table('bookings', function (Blueprint $bookings) use ($column): void {
                $bookings->dropConstrainedForeignId("{$column}_id");
            });
            Schema::dropIfExists($table);
        }
    }
};
