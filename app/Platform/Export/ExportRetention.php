<?php

declare(strict_types=1);

namespace App\Platform\Export;

use App\Platform\Schedule\ScheduledTask;

/**
 * The scheduled task `exports.retention` (NFR-OPS-015, ADR-0103 item 7): once a day it removes the
 * export files whose period ended, with their rows.
 */
final readonly class ExportRetention implements ScheduledTask
{
    public function __construct(private ExportFiles $files) {}

    public function name(): string
    {
        return 'exports.retention';
    }

    public function intervalMinutes(): int
    {
        return 24 * 60;
    }

    public function windowMinutes(): int
    {
        return 6 * 60;
    }

    public function run(): void
    {
        $this->files->removeExpired();
    }
}
