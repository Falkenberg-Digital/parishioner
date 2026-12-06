<?php

declare(strict_types=1);

namespace Tests\Support\Schedule;

use App\Platform\Schedule\ScheduledTask;
use App\Platform\Tenancy\CurrentTenant;
use RuntimeException;

/** A scheduled task of the tests: hourly, half an hour of window; notes each tenant it ran for and can fail. */
final class RecordTask implements ScheduledTask
{
    /** @var list<string> */
    public static array $ran = [];

    public static bool $fails = false;

    public function __construct(private readonly CurrentTenant $current) {}

    public function name(): string
    {
        return 'test.record';
    }

    public function intervalMinutes(): int
    {
        return 60;
    }

    public function windowMinutes(): int
    {
        return 30;
    }

    public function run(): void
    {
        self::$ran[] = $this->current->get()->key;
        if (self::$fails) {
            throw new RuntimeException('The digest could not be built.');
        }
    }
}
