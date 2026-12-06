<?php

declare(strict_types=1);

namespace App\Platform\Schedule;

/**
 * Work that runs for every served tenant at an interval (ADR-0036 item 6). The drain queues it once
 * when its last run started at least one interval ago, however many intervals were missed, and logs
 * a critical message when no run succeeded within the interval plus the window (NFR-OPS-019).
 */
interface ScheduledTask
{
    /** Unique among the tasks, for example `audit.retention`. */
    public function name(): string;

    public function intervalMinutes(): int;

    /** How late a run may succeed before the miss is reported. */
    public function windowMinutes(): int;

    /** Runs for the current tenant. A failure is retried like any job. */
    public function run(): void;
}
