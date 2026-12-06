<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's outbox and the keys of the messages its consumers have handled (ADR-0036 items 4
 * and 5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('message_key', 191)->unique();
            $table->string('handler', 191);
            $table->json('payload');
            $table->dateTime('created_at');
            $table->dateTime('relayed_at')->nullable();
            $table->index(['relayed_at', 'id']);
        });
        Schema::create('processed_messages', function (Blueprint $table): void {
            $table->string('message_key', 191)->primary();
            $table->string('handler', 191);
            $table->dateTime('processed_at');
            $table->unsignedInteger('repeats')->default(0);
            $table->dateTime('last_repeated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_messages');
        Schema::dropIfExists('outbox');
    }
};
