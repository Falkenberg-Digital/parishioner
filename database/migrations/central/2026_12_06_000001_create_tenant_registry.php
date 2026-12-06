<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant registry (ADR-0031 item 2): what it takes to find a tenant by host name and reach its
 * database, and nothing else (NFR-TEN-013). Database and user names are stored as the provider made
 * them (ADR-0019 item 3); the password is encrypted with the application key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('status', 16);
            $table->string('database', 64);
            $table->string('username', 80);
            $table->text('password');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });

        Schema::create('tenant_hosts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('host', 253)->unique();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_hosts');
        Schema::dropIfExists('tenants');
    }
};
