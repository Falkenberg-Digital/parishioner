<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\CalendarWeeks;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The weeks of the calendar (NFR-I18N-010, ADR-0085 items 3 and 10). */
#[CoversClass(CalendarWeeks::class)]
final class CalendarWeeksTest extends TestCase
{
    #[Requirement('FR-CAL-036')]
    #[Requirement('FR-CAL-033')]
    public function test_a_week_starts_on_the_tenants_first_day(): void
    {
        // Thursday, 10 December 2026.
        self::assertSame(['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'], CalendarWeeks::days('2026-12-10', 1));
        self::assertSame('2026-12-06', CalendarWeeks::days('2026-12-10', 7)[0]);
        self::assertSame('2026-12-05', CalendarWeeks::days('2026-12-10', 6)[0]);
        // The first day of the week is its own first day.
        self::assertSame('2026-12-07', CalendarWeeks::days('2026-12-07', 1)[0]);
        self::assertSame('2026-12-13', CalendarWeeks::days('2026-12-13', 7)[0]);
        self::assertSame('2026-12-19', CalendarWeeks::days('2026-12-13', 7)[6]);
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function isoWeeks(): iterable
    {
        yield 'a Thursday' => ['2026-12-10', 2026, 50];
        yield 'the first of January in the last week of the year before' => ['2027-01-01', 2026, 53];
        yield 'the last of December in the first week of the next year' => ['2024-12-30', 2025, 1];
        yield 'a year of 53 weeks' => ['2020-12-31', 2020, 53];
        yield 'the third of January, a Sunday' => ['2021-01-03', 2020, 53];
        yield 'the fourth of January is always in week 1' => ['2021-01-04', 2021, 1];
    }

    #[DataProvider('isoWeeks')]
    #[Requirement('NFR-I18N-010')]
    public function test_a_day_has_its_iso_week_and_week_year(string $day, int $year, int $week): void
    {
        self::assertSame(['year' => $year, 'week' => $week], CalendarWeeks::iso($day));
    }

    #[Requirement('NFR-I18N-010')]
    #[Requirement('FR-CAL-036')]
    public function test_a_week_is_named_by_the_iso_week_of_its_fourth_day(): void
    {
        // Sunday 27 December 2026 to Saturday 2 January 2027: Wednesday 30 December is in week 53.
        self::assertSame(['year' => 2026, 'week' => 53], CalendarWeeks::named('2027-01-02', 7));
        // Monday 28 December 2026 to Sunday 3 January 2027.
        self::assertSame(['year' => 2026, 'week' => 53], CalendarWeeks::named('2027-01-03', 1));
        self::assertSame(['year' => 2027, 'week' => 1], CalendarWeeks::named('2027-01-04', 1));
    }

    #[Requirement('FR-CAL-047')]
    public function test_a_day_moves_by_weeks_and_years(): void
    {
        self::assertSame('2026-12-17', CalendarWeeks::moved('2026-12-10', '+1 week'));
        self::assertSame('2026-11-12', CalendarWeeks::moved('2026-12-10', '-4 weeks'));
        self::assertSame('2027-12-10', CalendarWeeks::moved('2026-12-10', '+1 year'));
        // The day after the 29th of February in a year without one.
        self::assertSame('2023-03-01', CalendarWeeks::moved('2024-02-29', '-1 year'));
    }

    #[Requirement('FR-CAL-004')]
    public function test_a_day_outside_the_range_moves_to_its_nearest_end(): void
    {
        self::assertSame(['2026-12-10', false], CalendarWeeks::within('2026-12-10'));
        self::assertSame(['2000-01-01', true], CalendarWeeks::within('1999-12-31'));
        self::assertSame(['2000-01-01', false], CalendarWeeks::within('2000-01-01'));
        self::assertSame(['2099-12-31', false], CalendarWeeks::within('2099-12-31'));
        self::assertSame(['2099-12-31', true], CalendarWeeks::within('2100-01-01'));
    }

    public function test_only_days_that_exist_are_days(): void
    {
        self::assertTrue(CalendarWeeks::isDay('2028-02-29'));
        self::assertFalse(CalendarWeeks::isDay('2026-02-29'));
        self::assertFalse(CalendarWeeks::isDay('2026-12-1'));
        self::assertFalse(CalendarWeeks::isDay('today'));
        self::assertFalse(CalendarWeeks::isDay('2026-12-10T10:00'));
    }

    public function test_a_week_start_outside_one_to_seven_or_a_day_that_is_none_is_refused(): void
    {
        foreach ([[fn () => CalendarWeeks::days('2026-12-10', 0)], [fn () => CalendarWeeks::days('2026-12-10', 8)], [fn () => CalendarWeeks::iso('2026-02-30')], [fn () => CalendarWeeks::moved('x', '+1 day')]] as [$call]) {
            try {
                $call();
                self::fail('Refusal expected.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }
}
