<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every failed attempt of a background job, with its tenant, the job and the error (NFR-OPS-003, ADR-0036 item 3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_job_attempts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('job_uuid', 36);
            $table->string('job', 255);
            $table->unsignedSmallInteger('attempt');
            $table->string('error_class', 255);
            $table->string('error_message', 1000);
            $table->dateTime('occurred_at');
            $table->index('job_uuid');
            $table->index(['tenant_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_job_attempts');
    }
};
