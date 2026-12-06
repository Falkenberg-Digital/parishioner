<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invitations to open an account (ADR-0037 items 1 to 4). The token is stored only as its SHA-256
 * hash, set when the invitation is mailed; the inviting account is not a foreign key, so that the
 * invitation outlives it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('people')->restrictOnDelete();
            $table->string('language', 8);
            $table->unsignedBigInteger('invited_by')->nullable();
            $table->char('token_hash', 64)->nullable()->unique();
            $table->dateTime('created_at');
            $table->dateTime('expires_at');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('withdrawn_at')->nullable();
            $table->index(['person_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_invitations');
    }
};
