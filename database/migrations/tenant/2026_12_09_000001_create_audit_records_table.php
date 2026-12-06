<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's audit trail (ADR-0035 item 2): written only by Platform's audit store, never updated.
 * The actor is not a foreign key, so that a record outlives the account it names.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_records', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('occurred_at');
            $table->string('action', 60);
            $table->unsignedBigInteger('actor_account_id')->nullable();
            $table->string('actor_label', 100)->nullable();
            $table->string('subject_type', 40);
            $table->string('subject_id', 100)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('channel', 10);
            $table->string('address', 45)->nullable();
            $table->index('occurred_at');
            $table->index(['actor_account_id', 'occurred_at']);
            $table->index(['action', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_records');
    }
};
