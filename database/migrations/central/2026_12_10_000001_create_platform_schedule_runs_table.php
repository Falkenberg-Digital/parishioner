<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Each run of a scheduled task with its tenant, start, end and outcome, and each reported miss (ADR-0036 item 6). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_schedule_runs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('task', 100);
            $table->dateTime('queued_at');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('outcome', 10);
            $table->string('error', 1000)->nullable();
            $table->index(['tenant_id', 'task', 'outcome', 'queued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_schedule_runs');
    }
};
