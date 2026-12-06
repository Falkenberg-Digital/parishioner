<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Access tokens for feeds, personal pages and machine clients (ADR-0045 item 2): the value is stored
 * only as its SHA-256 hash; a token goes with its account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('scope', 100);
            $table->string('label', 100);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('created_at');
            $table->dateTime('expires_at');
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedBigInteger('replaced_by')->nullable();
            $table->index(['account_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_tokens');
    }
};
