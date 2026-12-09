<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The files of exports made in the background (INT-EXP-020, NFR-OPS-015, ADR-0103 items 6 and 7): for
 * whom, what and in which format, its state, its size and until when it is kept. The file itself lies
 * on the tenant's disk under a random name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('title', 200);
            $table->string('format', 20);
            $table->string('state', 10);
            $table->string('file_name', 255)->nullable();
            $table->string('stored_name', 64)->nullable()->unique();
            $table->string('content_type', 120)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedBigInteger('bytes')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('downloaded_at')->nullable();
            $table->index(['account_id', 'created_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_files');
    }
};
