<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Metrics;

use App\Modules\Metrics\Domain\Buckets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/** The days and the spans the trends of the dashboard count (ADR-0108). */
#[CoversClass(Buckets::class)]
final class BucketsTest extends TestCase
{
    public function test_a_day_moves_by_whole_days(): void
    {
        self::assertSame('2026-12-14', Buckets::moved('2026-12-10', 4));
        self::assertSame('2026-12-06', Buckets::moved('2026-12-10', -4));
        self::assertSame('2026-12-10', Buckets::moved('2026-12-10', 0));
    }

    public function test_a_day_moves_over_the_turn_of_the_year(): void
    {
        self::assertSame('2027-01-01', Buckets::moved('2026-12-31', 1));
        self::assertSame('2026-12-31', Buckets::moved('2027-01-01', -1));
        // The day of the week stays when a year is 364 days long.
        self::assertSame('2025-12-08', Buckets::moved('2026-12-07', -364));
        self::assertSame('2027-03-01', Buckets::moved('2026-12-07', 84));
    }

    public function test_a_day_moves_over_the_day_a_year_without_has_not(): void
    {
        self::assertSame('2024-02-29', Buckets::moved('2023-03-01', 365));
        self::assertSame('2024-02-28', Buckets::moved('2024-02-29', -1));
        self::assertSame('2023-03-01', Buckets::moved('2023-02-28', 1));
    }

    public function test_a_week_is_the_seven_days_from_the_day_it_starts_on(): void
    {
        self::assertSame([
            '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13',
        ], Buckets::week('2026-12-07'));
        // A week that runs over the turn of the year.
        self::assertSame([
            '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-03',
        ], Buckets::week('2026-12-28'));
    }

    public function test_a_day_has_its_number_in_the_week(): void
    {
        self::assertSame(1, Buckets::weekday('2026-12-07'));
        self::assertSame(4, Buckets::weekday('2026-12-10'));
        self::assertSame(7, Buckets::weekday('2026-12-13'));
        self::assertSame(5, Buckets::weekday('2027-01-01'));
    }

    public function test_a_month_is_the_calendar_month_of_a_day(): void
    {
        self::assertSame(['2026-12-01', '2026-12-31'], Buckets::month('2026-12-10'));
        self::assertSame(['2026-02-01', '2026-02-28'], Buckets::month('2026-02-10'));
        // A year with the 29th of February.
        self::assertSame(['2024-02-01', '2024-02-29'], Buckets::month('2024-02-10'));
        self::assertSame(['2026-01-01', '2026-01-31'], Buckets::month('2026-01-31'));
    }

    public function test_the_month_before_the_month_of_a_day(): void
    {
        self::assertSame(['2026-11-01', '2026-11-30'], Buckets::previousMonth('2026-12-10'));
        self::assertSame(['2026-01-01', '2026-01-31'], Buckets::previousMonth('2026-02-10'));
        // The turn of the year.
        self::assertSame(['2025-12-01', '2025-12-31'], Buckets::previousMonth('2026-01-10'));
        self::assertSame(['2024-02-01', '2024-02-29'], Buckets::previousMonth('2024-03-10'));
    }
}
