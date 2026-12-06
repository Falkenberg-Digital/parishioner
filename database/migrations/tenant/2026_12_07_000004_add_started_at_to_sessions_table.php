<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The instant each session started, shown in the user's list of sessions (ADR-0033 item 3). The
 * database sets it when Laravel inserts the row, and no update touches it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sessions', function (Blueprint $table): void {
            $table->integer('started_at')->nullable()->default(DB::raw('(UNIX_TIMESTAMP())'))->after('payload');
        });
    }

    public function down(): void
    {
        Schema::table('sessions', function (Blueprint $table): void {
            $table->dropColumn('started_at');
        });
    }
};
