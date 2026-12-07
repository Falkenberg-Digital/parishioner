<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Domain\DateValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The date values of a criterion (FR-LST-011, ADR-0077 item 4). */
#[CoversClass(DateValue::class)]
final class DateValueTest extends TestCase
{
    /** @return iterable<string, array{int|string, ?array{day: string, time: ?string}}> */
    public static function values(): iterable
    {
        yield 'a day' => ['2026-12-24', ['day' => '2026-12-24', 'time' => null]];
        yield 'a leap day' => ['2028-02-29', ['day' => '2028-02-29', 'time' => null]];
        yield 'a wall time' => ['2026-12-24T17:30', ['day' => '2026-12-24', 'time' => '17:30']];
        yield 'midnight' => ['2026-12-24T00:00', ['day' => '2026-12-24', 'time' => '00:00']];
        yield 'the last minute' => ['2026-12-24T23:59', ['day' => '2026-12-24', 'time' => '23:59']];
        yield 'today' => ['today', ['day' => '2026-12-31', 'time' => null]];
        yield 'tomorrow, in the next year' => ['today+1', ['day' => '2027-01-01', 'time' => null]];
        yield 'yesterday' => ['today-1', ['day' => '2026-12-30', 'time' => null]];
        yield 'today and no day more' => ['today+0', ['day' => '2026-12-31', 'time' => null]];
        yield 'two months back' => ['today-61', ['day' => '2026-10-31', 'time' => null]];
        yield 'the farthest day' => ['today+36600', ['day' => '2127-03-17', 'time' => null]];
        yield 'beyond the farthest day' => ['today+36601', null];
        yield 'a day that does not exist' => ['2026-02-30', null];
        yield 'a month that does not exist' => ['2026-13-01', null];
        yield 'an hour that does not exist' => ['2026-12-24T24:00', null];
        yield 'a minute that does not exist' => ['2026-12-24T12:60', null];
        yield 'seconds' => ['2026-12-24T12:00:00', null];
        yield 'a space for the T' => ['2026-12-24 12:00', null];
        yield 'a short year' => ['26-12-24', null];
        yield 'words' => ['tomorrow', null];
        yield 'today with a unit' => ['today+1w', null];
        yield 'today with a space' => ['today + 1', null];
        yield 'today with six digits' => ['today+100000', null];
        yield 'text around a day' => ['x2026-12-24', null];
        yield 'a line more' => ["2026-12-24\n", null];
        yield 'a number' => [20261224, null];
        yield 'nothing' => ['', null];
    }

    /** @param ?array{day: string, time: ?string} $resolved */
    #[DataProvider('values')]
    #[Requirement('FR-LST-011')]
    public function test_a_value_names_a_day_a_wall_time_or_a_day_relative_to_today(int|string $value, ?array $resolved): void
    {
        self::assertSame($resolved, DateValue::resolve($value, '2026-12-31'));
    }

    #[Requirement('FR-LST-011')]
    public function test_a_day_covers_all_its_minutes_and_a_wall_time_one(): void
    {
        self::assertSame(['2026-12-24 00:00', '2026-12-24 23:59'], DateValue::span('2026-12-24', '2026-12-31'));
        self::assertSame(['2026-12-24 17:30', '2026-12-24 17:30'], DateValue::span('2026-12-24T17:30', '2026-12-31'));
        self::assertSame(['2027-01-07 00:00', '2027-01-07 23:59'], DateValue::span('today+7', '2026-12-31'));
        self::assertNull(DateValue::span('never', '2026-12-31'));
    }
}
