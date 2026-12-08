<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Change notices to the tenant's website (FR-PUB-060, INT-WEB-002, INT-WEB-019, ADR-0100 item 12):
 * the signing key, kept encrypted and apart from the audited settings, and the state of the last
 * notice per record, without personal data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_keys', function (Blueprint $table): void {
            $table->id();
            $table->text('sealed');
            $table->foreignId('created_by')->nullable();
            $table->dateTime('created_at');
        });
        Schema::create('website_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record');
            $table->string('state', 12);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->dateTime('changed_at');
            $table->dateTime('attempted_at')->nullable();
            $table->string('reason', 120)->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->unique(['kind', 'record']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_deliveries');
        Schema::dropIfExists('website_keys');
    }
};
