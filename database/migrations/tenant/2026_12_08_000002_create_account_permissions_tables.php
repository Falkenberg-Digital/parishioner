<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Grants of permissions to accounts, each for the whole tenant or for listed parishes (ADR-0034 item 2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_permissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('permission', 40);
            $table->unique(['account_id', 'permission']);
        });

        Schema::create('account_permission_parishes', function (Blueprint $table): void {
            $table->foreignId('account_permission_id')->constrained('account_permissions')->cascadeOnDelete();
            $table->foreignId('parish_id')->constrained('parishes')->restrictOnDelete();
            $table->primary(['account_permission_id', 'parish_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_permission_parishes');
        Schema::dropIfExists('account_permissions');
    }
};
