<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Export profiles of the accounts (FR-USR-018, ADR-0102 item 1): a name, the calendar feed format and
 * the file export options; one profile of an account is its default. A feed counts its requests
 * (ADR-0102 item 12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('feed_format', 40);
            $table->json('options')->nullable();
            $table->boolean('is_default')->default(false);
            $table->dateTime('created_at');
            $table->dateTime('changed_at');
            $table->unique(['account_id', 'name']);
        });
        Schema::table('access_tokens', function (Blueprint $table): void {
            $table->unsignedInteger('use_count')->default(0)->after('last_used_at');
        });
    }

    public function down(): void
    {
        Schema::table('access_tokens', function (Blueprint $table): void {
            $table->dropColumn('use_count');
        });
        Schema::dropIfExists('export_profiles');
    }
};
