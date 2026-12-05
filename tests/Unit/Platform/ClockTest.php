<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Platform\Time\FrozenClock;
use App\Platform\Time\SystemClock;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(FrozenClock::class)]
#[CoversClass(SystemClock::class)]
#[Requirement('NFR-I18N-007')]
final class ClockTest extends TestCase
{
    public function test_the_frozen_clock_stores_the_instant_in_utc(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-03-29 03:30:00', new \DateTimeZone('Europe/Zurich')));

        self::assertSame('2026-03-29T01:30:00+00:00', $clock->now()->format(DATE_ATOM));
        self::assertSame('UTC', $clock->now()->getTimezone()->getName());
    }

    public function test_the_frozen_clock_moves_only_when_told(): void
    {
        $clock = new FrozenClock(new DateTimeImmutable('2026-01-01T00:00:00Z'));
        $before = $clock->now();

        self::assertEquals($before, $clock->now());
        $clock->advance(new DateInterval('PT90M'));
        self::assertSame('2026-01-01T01:30:00+00:00', $clock->now()->format(DATE_ATOM));
    }

    public function test_the_system_clock_reads_the_current_time_in_utc(): void
    {
        $before = time();
        $now = (new SystemClock)->now();

        self::assertSame('UTC', $now->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before, $now->getTimestamp());
        self::assertLessThanOrEqual(time(), $now->getTimestamp());
    }
}
