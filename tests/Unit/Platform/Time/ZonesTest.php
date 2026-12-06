<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Time;

use App\Platform\Time\Zones;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(Zones::class)]
#[Requirement('NFR-I18N-007')]
#[Requirement('NFR-I18N-009')]
final class ZonesTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function wallTimes(): iterable
    {
        yield 'winter in Zurich' => ['2026-01-15 09:00:00', 'Europe/Zurich', '2026-01-15T08:00:00Z'];
        yield 'summer in Zurich' => ['2026-07-15 09:00:00', 'Europe/Zurich', '2026-07-15T07:00:00Z'];
        yield 'the hour before the spring gap' => ['2026-03-29 01:59:59', 'Europe/Zurich', '2026-03-29T00:59:59Z'];
        yield 'a time in the spring gap moves forward' => ['2026-03-29 02:30:00', 'Europe/Zurich', '2026-03-29T01:30:00Z'];
        yield 'the end of the spring gap' => ['2026-03-29 03:00:00', 'Europe/Zurich', '2026-03-29T01:00:00Z'];
        yield 'a repeated autumn time is the earlier instant' => ['2026-10-25 02:30:00', 'Europe/Zurich', '2026-10-25T00:30:00Z'];
        yield 'after the repeated hour' => ['2026-10-25 03:00:00', 'Europe/Zurich', '2026-10-25T02:00:00Z'];
        yield 'New York in the spring gap' => ['2026-03-08 02:15:00', 'America/New_York', '2026-03-08T07:15:00Z'];
        yield 'New York repeated hour' => ['2026-11-01 01:30:00', 'America/New_York', '2026-11-01T05:30:00Z'];
        yield 'a zone without daylight saving' => ['2026-06-01 12:00:00', 'UTC', '2026-06-01T12:00:00Z'];
        yield 'Lord Howe moves forward by half an hour' => ['2026-10-04 02:15:00', 'Australia/Lord_Howe', '2026-10-03T15:45:00Z'];
    }

    #[DataProvider('wallTimes')]
    public function test_a_wall_time_becomes_its_instant(string $wallTime, string $zone, string $instant): void
    {
        self::assertSame($instant, Zones::instant($wallTime, $zone)->format('Y-m-d\TH:i:s\Z'));
        self::assertSame('+00:00', Zones::instant($wallTime, $zone)->format('P'));
    }

    public function test_an_instant_becomes_its_wall_time(): void
    {
        $instant = new DateTimeImmutable('2026-10-25T01:30:00Z');

        self::assertSame('2026-10-25 02:30:00', Zones::wallTime($instant, 'Europe/Zurich'));
        self::assertSame('2026-10-25 01:30:00', Zones::wallTime($instant, 'UTC'));
    }

    public function test_it_knows_the_zones_of_the_database(): void
    {
        self::assertContains('Europe/Zurich', Zones::all());
        self::assertTrue(Zones::isKnown('Europe/Zurich'));
        self::assertFalse(Zones::isKnown('Europe/Atlantis'));
        self::assertFalse(Zones::isKnown('europe/zurich'));
    }

    public function test_an_unknown_zone_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Zones::instant('2026-01-01 00:00:00', 'Europe/Atlantis');
    }

    public function test_an_unknown_zone_is_refused_for_a_wall_time(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Zones::wallTime(new DateTimeImmutable('@0'), 'Mars/Olympus');
    }

    /** @return iterable<string, array{string}> */
    public static function malformed(): iterable
    {
        yield 'no seconds' => ['2026-01-01 00:00'];
        yield 'a day that does not exist' => ['2026-02-30 10:00:00'];
        yield 'an hour that does not exist' => ['2026-01-01 25:00:00'];
        yield 'trailing text' => ['2026-01-01 00:00:00x'];
    }

    #[DataProvider('malformed')]
    public function test_a_malformed_wall_time_is_refused(string $wallTime): void
    {
        $this->expectException(InvalidArgumentException::class);

        Zones::instant($wallTime, 'Europe/Zurich');
    }
}
