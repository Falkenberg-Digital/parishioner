<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The role and service catalogs of the Scheduling module (ADR-0049). A shipped default has a key and
 * no name until it is renamed; nothing is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['roles', 'services'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name): void {
                $table->id();
                $table->string('default_key', 40)->nullable()->unique();
                $table->string('name', 100)->nullable();
                if ($name === 'services') {
                    $table->string('carries', 10);
                }
                $table->unsignedInteger('display_order')->nullable();
                $table->boolean('active')->default(true);
                $table->dateTime('created_at');
                $table->dateTime('updated_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
        Schema::dropIfExists('roles');
    }
};
