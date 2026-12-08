<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Print channels and advertising channels as catalogs of the tenant and the channels of a booking
 * (FR-EVT-020, FR-PUB-052, FR-PUB-058, ADR-0098 items 1 to 3); the print channel of a calendar day
 * entry (item 5); the filing of a saved list under a print channel and the column set of a channel,
 * which belong to the module Lists (item 7). No channel is shipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['print_channels', 'advertising_channels'] as $catalog) {
            Schema::create($catalog, function (Blueprint $table): void {
                $table->id();
                $table->string('default_key', 40)->nullable()->unique();
                $table->string('name', 100)->nullable();
                $table->unsignedInteger('display_order')->nullable();
                $table->boolean('active')->default(true);
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
            });
        }
        Schema::create('booking_print_channels', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('print_channel_id')->constrained('print_channels')->restrictOnDelete();
            $table->primary(['booking_id', 'print_channel_id']);
            $table->index('print_channel_id');
        });
        Schema::create('booking_advertising_channels', function (Blueprint $table): void {
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('advertising_channel_id')->constrained('advertising_channels')->restrictOnDelete();
            $table->primary(['booking_id', 'advertising_channel_id']);
            $table->index('advertising_channel_id');
        });
        // The channel is referenced by number, without a foreign key: Accounts uses no other module.
        Schema::table('calendar_day_entries', function (Blueprint $table): void {
            $table->unsignedBigInteger('print_channel_id')->nullable()->after('parish_id');
            $table->index('print_channel_id');
        });
        Schema::table('saved_lists', function (Blueprint $table): void {
            $table->unsignedBigInteger('print_channel_id')->nullable()->after('list_group_id');
            $table->index('print_channel_id');
        });
        Schema::create('print_channel_columns', function (Blueprint $table): void {
            $table->unsignedBigInteger('print_channel_id')->primary();
            // The names of the attributes, in the order they are shown.
            $table->json('columns');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_channel_columns');
        Schema::table('saved_lists', function (Blueprint $table): void {
            $table->dropIndex(['print_channel_id']);
            $table->dropColumn('print_channel_id');
        });
        Schema::table('calendar_day_entries', function (Blueprint $table): void {
            $table->dropIndex(['print_channel_id']);
            $table->dropColumn('print_channel_id');
        });
        Schema::dropIfExists('booking_advertising_channels');
        Schema::dropIfExists('booking_print_channels');
        Schema::dropIfExists('advertising_channels');
        Schema::dropIfExists('print_channels');
    }
};
