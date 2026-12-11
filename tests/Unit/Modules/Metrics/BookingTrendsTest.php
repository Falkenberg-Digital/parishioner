<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Metrics;

use App\Modules\Lists\Contracts\CalendarWeeks;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListTally;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Metrics\Application\BookingTrends;
use App\Modules\Metrics\Contracts\BookingWeek;
use App\Modules\Metrics\Contracts\RoomUse;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Domain\Buckets;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The trends of the bookings of the tenant (ADR-0108): the weeks around the current one, the days
 * of the week before it and the rooms of the month. It is 10 December 2026 in the morning; the
 * tenant lives in Europe/Zurich and its week starts on Monday.
 */
#[CoversClass(BookingTrends::class)]
#[CoversClass(Trends::class)]
#[CoversClass(BookingWeek::class)]
#[CoversClass(RoomUse::class)]
#[UsesClass(Buckets::class)]
#[UsesClass(CalendarWeeks::class)]
#[UsesClass(ListDefinition::class)]
#[UsesClass(ListTally::class)]
#[UsesClass(ListView::class)]
#[UsesClass(RegionalPreferences::class)]
#[UsesClass(FrozenClock::class)]
#[UsesClass(ListColumn::class)]
#[UsesClass(ListReader::class)]
#[UsesClass(ListSort::class)]
final class BookingTrendsTest extends TestCase
{
    /** The calls the trends make, in their order: attribute, kinds, from, until, cancelled, reader. */
    private const array CALLS = [
        'start event 2026-09-14 2027-03-07 no 21',
        'start rental 2026-09-14 2027-03-07 yes 21',
        'start blocked_period 2026-09-14 2027-03-07 yes 21',
        'start event 2025-09-15 2026-03-08 no 21',
        'start rental 2025-09-15 2026-03-08 yes 21',
        'start blocked_period 2025-09-15 2026-03-08 yes 21',
        'rooms event+rental 2026-12-01 2026-12-31 no 21',
        'rooms event+rental 2026-11-01 2026-11-30 no 21',
    ];

    /** @var list<string> what the evaluation was asked */
    private array $asked = [];

    /**
     * An evaluation that answers the calls of the trends with the given lines.
     *
     * @param  array<string, list<ListTally>>  $answers  by the call
     */
    private function evaluation(array $answers): ListEvaluation
    {
        $evaluation = self::createStub(ListEvaluation::class);
        $evaluation->method('statistic')->willReturnCallback(function (ListDefinition $definition, string $attribute, ?ListView $view = null) use ($answers): array {
            $call = self::call($definition, $attribute, $view);
            $this->asked[] = $call;

            return $answers[$call] ?? [];
        });

        return $evaluation;
    }

    /**
     * The call the trends make, as it is written down.
     */
    private static function call(ListDefinition $definition, string $attribute, ?ListView $view): string
    {
        $kinds = implode('+', array_map(static fn (BookingKind $kind): string => $kind->value, $definition->kinds));

        return $attribute.' '.$kinds.' '.($view?->from ?? 'none').' '.($view?->until ?? 'none')
            .' '.($view?->cancelled === false ? 'no' : 'yes').' '.($view?->reader ?? 'none');
    }

    /**
     * @param  array<string, list<ListTally>>  $answers
     */
    private function trends(array $answers, int $weekStart = 1, string $now = '2026-12-10 09:00:00'): Trends
    {
        $trends = new BookingTrends($this->evaluation($answers), new FrozenClock(new DateTimeImmutable($now.' UTC')), self::regional($weekStart));

        return $trends->trends(new ListReader(5, 21, false));
    }

    private static function regional(int $weekStart): Regional
    {
        return new class($weekStart) implements Regional
        {
            public function __construct(private int $weekStart) {}

            public function current(): RegionalPreferences
            {
                return new RegionalPreferences(['en'], 'CH', 'Europe/Zurich', 'dmy', $this->weekStart);
            }
        };
    }

    /**
     * The weeks of the trends, one line each.
     *
     * @return list<string>
     */
    private static function weeks(Trends $trends): array
    {
        return array_map(static fn (BookingWeek $week): string => $week->first.'|'.implode('|', array_values($week->bookings)).'|'.($week->lastYear ?? 'none'), $trends->weeks);
    }

    /**
     * The rooms of the trends, one line each.
     *
     * @return list<array{int, int, int}>
     */
    private static function rooms(Trends $trends): array
    {
        return array_map(static fn (RoomUse $room): array => [$room->room, $room->thisMonth, $room->lastMonth], $trends->rooms);
    }

    public function test_the_trends_count_the_bookings_of_every_kind_by_the_day_they_start_on(): void
    {
        $trends = $this->trends($this->answers());

        self::assertSame([
            '2026-09-14|0|0|0|0',
            '2026-09-21|0|0|0|0',
            '2026-09-28|0|0|0|0',
            '2026-10-05|1|1|1|0',
            '2026-10-12|0|0|0|0',
            '2026-10-19|0|0|0|0',
            '2026-10-26|0|0|0|0',
            '2026-11-02|0|0|0|0',
            '2026-11-09|0|0|0|0',
            '2026-11-16|0|0|0|0',
            '2026-11-23|0|0|0|0',
            '2026-11-30|0|0|0|0',
            '2026-12-07|3|1|1|4',
            '2026-12-14|0|0|0|0',
            '2026-12-21|0|0|0|0',
            '2026-12-28|0|0|0|0',
            '2027-01-04|0|0|0|0',
            '2027-01-11|0|0|0|0',
            '2027-01-18|0|0|0|0',
            '2027-01-25|0|0|0|0',
            '2027-02-01|0|0|0|0',
            '2027-02-08|0|0|0|0',
            '2027-02-15|0|0|0|0',
            '2027-02-22|0|0|0|0',
            '2027-03-01|0|0|0|0',
        ], self::weeks($trends));
    }

    public function test_the_trends_ask_the_lists_of_the_span_of_the_weeks_and_of_the_year_before(): void
    {
        $this->trends($this->answers());

        self::assertSame(self::CALLS, $this->asked);
    }

    public function test_the_days_of_the_week_count_the_events_and_the_rentals_of_the_weeks_before_the_current_one(): void
    {
        $trends = $this->trends($this->answers());

        // The event of a Monday and the rental of a Wednesday in the weeks before; the blocked
        // period of the Monday counts for the week, not for the day of the week.
        self::assertSame([1 => 1, 2 => 0, 3 => 1, 4 => 0, 5 => 0, 6 => 0, 7 => 0], $trends->weekdays);
    }

    public function test_the_rooms_of_the_month_are_the_most_used_first(): void
    {
        $trends = $this->trends($this->answers());

        self::assertSame([
            [5, 4, 1],
            [3, 4, 0],
            [9, 2, 0],
            [1, 1, 0],
            [2, 1, 0],
        ], self::rooms($trends));
    }

    public function test_a_year_without_a_booking_leaves_the_year_before_unknown(): void
    {
        $answers = $this->answers();
        unset($answers['start event 2025-09-15 2026-03-08 no 21'], $answers['start rental 2025-09-15 2026-03-08 yes 21']);
        $trends = $this->trends($answers);

        foreach ($trends->weeks as $week) {
            self::assertNull($week->lastYear);
        }
    }

    public function test_the_weeks_start_on_the_first_day_of_the_week_of_the_tenant(): void
    {
        $trends = $this->trends($this->answers(), weekStart: 7);

        // The week of Sunday 6 December 2026, twelve weeks before and after it.
        self::assertSame('2026-09-13', $trends->weeks[0]->first);
        self::assertSame('2026-12-06', $trends->weeks[12]->first);
        self::assertSame('2027-02-28', $trends->weeks[24]->first);
        self::assertCount(25, $trends->weeks);
        // The span of the weeks and of the year before it moves with them.
        self::assertSame([
            'start event 2026-09-13 2027-03-06 no 21',
            'start rental 2026-09-13 2027-03-06 yes 21',
            'start blocked_period 2026-09-13 2027-03-06 yes 21',
            'start event 2025-09-14 2026-03-07 no 21',
            'start rental 2025-09-14 2026-03-07 yes 21',
            'start blocked_period 2025-09-14 2026-03-07 yes 21',
            'rooms event+rental 2026-12-01 2026-12-31 no 21',
            'rooms event+rental 2026-11-01 2026-11-30 no 21',
        ], $this->asked);
    }

    public function test_the_month_of_the_rooms_is_the_calendar_month_of_today(): void
    {
        $this->trends($this->answers(), now: '2026-02-15 09:00:00');

        self::assertContains('rooms event+rental 2026-02-01 2026-02-28 no 21', $this->asked);
        self::assertContains('rooms event+rental 2026-01-01 2026-01-31 no 21', $this->asked);
    }

    /**
     * The answers of the evaluation: the bookings of the span of the weeks and of the year before,
     * and the rooms of the month and of the month before.
     *
     * @return array<string, list<ListTally>>
     */
    private function answers(): array
    {
        return [
            'start event 2026-09-14 2027-03-07 no 21' => [
                new ListTally('2026-10-05', 1, 1),
                new ListTally('2026-12-09', 2, 2),
                new ListTally('2026-12-11', 1, 1),
            ],
            'start rental 2026-09-14 2027-03-07 yes 21' => [
                new ListTally('2026-10-07', 1, 1),
                new ListTally('2026-12-11', 1, 1),
            ],
            'start blocked_period 2026-09-14 2027-03-07 yes 21' => [
                new ListTally('2026-10-05', 1, 1),
                new ListTally('2026-12-12', 1, 1),
            ],
            'start event 2025-09-15 2026-03-08 no 21' => [
                new ListTally('2025-12-10', 3, 3),
            ],
            'start rental 2025-09-15 2026-03-08 yes 21' => [
                new ListTally('2025-12-11', 1, 1),
            ],
            'start blocked_period 2025-09-15 2026-03-08 yes 21' => [],
            'rooms event+rental 2026-12-01 2026-12-31 no 21' => [
                new ListTally(5, 4, 4),
                new ListTally(3, 4, 4),
                new ListTally(9, 2, 2),
                new ListTally(1, 1, 1),
                new ListTally(7, 1, 1),
                new ListTally(2, 1, 1),
            ],
            'rooms event+rental 2026-11-01 2026-11-30 no 21' => [
                new ListTally(5, 1, 1),
            ],
        ];
    }
}
