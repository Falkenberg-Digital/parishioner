<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Operator actions that affect a tenant, with the operator, the action, the time and the outcome (NFR-OPS-020). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_operations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('operator', 100);
            $table->string('action', 64);
            $table->string('outcome', 16);
            $table->dateTime('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_operations');
    }
};
