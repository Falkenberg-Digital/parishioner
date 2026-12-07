<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\CalendarMonths;
use App\Modules\Lists\Contracts\CalendarWeeks;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The months of the calendar (FR-CAL-024, FR-CAL-035, ADR-0085 item 19). */
#[CoversClass(CalendarMonths::class)]
#[UsesClass(CalendarWeeks::class)]
final class CalendarMonthsTest extends TestCase
{
    #[Requirement('FR-CAL-024')]
    public function test_a_month_has_exactly_its_own_days_in_order(): void
    {
        $december = CalendarMonths::days('2026-12-10');
        self::assertCount(31, $december);
        self::assertSame('2026-12-01', $december[0]);
        self::assertSame('2026-12-31', $december[30]);
        self::assertCount(28, CalendarMonths::days('2027-02-14'));
        self::assertCount(29, CalendarMonths::days('2028-02-29'));
        self::assertSame('2028-02-29', CalendarMonths::days('2028-02-01')[28]);
        self::assertCount(30, CalendarMonths::days('2026-04-30'));
    }

    #[Requirement('FR-CAL-024')]
    public function test_a_month_is_named_by_its_year_and_number(): void
    {
        self::assertSame(['year' => 2026, 'month' => 12], CalendarMonths::named('2026-12-31'));
        self::assertSame(['year' => 2000, 'month' => 1], CalendarMonths::named('2000-01-01'));
    }

    #[Requirement('FR-CAL-035')]
    public function test_a_month_moves_by_months_and_years_from_its_first_day(): void
    {
        // The 31st of a month never spills into the month after the next.
        self::assertSame('2027-02-01', CalendarMonths::moved('2027-01-31', 1));
        self::assertSame('2026-11-01', CalendarMonths::moved('2026-12-31', -1));
        self::assertSame('2027-12-01', CalendarMonths::moved('2026-12-10', 12));
        self::assertSame('2025-12-01', CalendarMonths::moved('2026-12-10', -12));
        self::assertSame('2027-01-01', CalendarMonths::moved('2026-12-10', 1));
        self::assertSame('2026-12-01', CalendarMonths::moved('2026-12-10', 0));
    }

    #[Requirement('FR-CAL-056')]
    public function test_a_day_moves_by_months_to_the_same_day_or_the_last_of_a_shorter_month(): void
    {
        self::assertSame('2027-02-28', CalendarMonths::shifted('2027-01-31', 1));
        self::assertSame('2028-02-28', CalendarMonths::shifted('2027-02-28', 12));
        self::assertSame('2028-02-29', CalendarMonths::shifted('2028-03-31', -1));
        self::assertSame('2027-02-28', CalendarMonths::shifted('2028-02-29', -12));
        self::assertSame('2026-11-10', CalendarMonths::shifted('2026-12-10', -1));
        self::assertSame('2027-12-10', CalendarMonths::shifted('2026-12-10', 12));
    }

    #[Requirement('FR-CAL-012')]
    public function test_a_year_has_exactly_its_own_days_in_order(): void
    {
        $year = CalendarMonths::year('2026-07-15');
        self::assertCount(365, $year);
        self::assertSame('2026-01-01', $year[0]);
        self::assertSame('2026-12-31', $year[364]);
        self::assertSame(array_values(array_unique($year)), $year);
        $leap = CalendarMonths::year('2028-12-31');
        self::assertCount(366, $leap);
        self::assertContains('2028-02-29', $leap);
    }

    public function test_a_day_that_does_not_exist_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CalendarMonths::days('2026-02-30');
    }
}
