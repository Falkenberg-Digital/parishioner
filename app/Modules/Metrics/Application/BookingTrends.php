<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Application;

use App\Modules\Lists\Contracts\CalendarWeeks;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Metrics\Contracts\BookingWeek;
use App\Modules\Metrics\Contracts\RoomUse;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Domain\Buckets;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeZone;

/**
 * The trends of the bookings of the tenant (ADR-0108): the weeks around the current one, the days
 * of the week before it and the rooms of the month. Every count asks the lists, so it holds only
 * what the reader may see.
 */
final readonly class BookingTrends
{
    /** The weeks before and after the current one. */
    private const int WEEKS = 12;

    /** The days a year earlier, so that the days of the week of the weeks match. */
    private const int YEAR = 364;

    /** The rooms the trends name. */
    private const int ROOMS = 5;

    public function __construct(
        private ListEvaluation $evaluation,
        private Clock $clock,
        private Regional $regional,
    ) {}

    public function trends(ListReader $reader): Trends
    {
        $today = $this->today();
        $weeks = $this->weeks(CalendarWeeks::days($today, $this->regional->current()->weekStart)[0]);
        $lastYear = array_map(static fn (string $day): string => Buckets::moved($day, -self::YEAR), $weeks);

        $counts = $this->counts($reader, $weeks[0], Buckets::moved($weeks[count($weeks) - 1], Buckets::DAYS - 1));
        $before = $this->counts($reader, $lastYear[0], Buckets::moved($lastYear[count($lastYear) - 1], Buckets::DAYS - 1));

        return new Trends(
            $this->bookingWeeks($weeks, $lastYear, $counts, $before),
            $this->weekdays($weeks, $counts),
            $this->rooms($reader, $today),
        );
    }

    /**
     * The first days of the weeks around the current one.
     *
     * @return list<string>
     */
    private function weeks(string $current): array
    {
        $weeks = [];
        for ($offset = -self::WEEKS; $offset <= self::WEEKS; $offset++) {
            $weeks[] = Buckets::moved($current, $offset * Buckets::DAYS);
        }

        return $weeks;
    }

    /**
     * The bookings of every kind by the local day they start on.
     *
     * @return array<string, array<string, int>>
     */
    private function counts(ListReader $reader, string $from, string $until): array
    {
        $counts = [];
        foreach (BookingKind::cases() as $kind) {
            // Only an event has a status; a rental and a blocked period have none.
            $view = new ListView($reader->person, from: $from, until: $until, cancelled: $kind !== BookingKind::Event);
            $days = [];
            foreach ($this->evaluation->statistic(new ListDefinition([$kind]), 'start', $view) as $tally) {
                if (! is_string($tally->value)) {
                    continue;
                }
                $days[$tally->value] = $tally->bookings;
            }
            $counts[$kind->value] = $days;
        }

        return $counts;
    }

    /**
     * The weeks of the trends, with the bookings of the year before them.
     *
     * @param  list<string>  $weeks
     * @param  list<string>  $lastYear
     * @param  array<string, array<string, int>>  $counts
     * @param  array<string, array<string, int>>  $before
     * @return list<BookingWeek>
     */
    private function bookingWeeks(array $weeks, array $lastYear, array $counts, array $before): array
    {
        $held = self::total($before) > 0;
        $bookingWeeks = [];
        foreach ($weeks as $position => $first) {
            $bookings = [];
            foreach (BookingKind::cases() as $kind) {
                $bookings[$kind->value] = self::sum($counts[$kind->value] ?? [], Buckets::week($first));
            }
            $bookingWeeks[] = new BookingWeek(
                $first,
                $bookings,
                $held ? self::sumAll($before, Buckets::week($lastYear[$position])) : null,
            );
        }

        return $bookingWeeks;
    }

    /**
     * The bookings of the days of the week in the weeks before the current one; the events and the
     * rentals, without the blocked periods.
     *
     * @param  list<string>  $weeks
     * @param  array<string, array<string, int>>  $counts
     * @return array<int, int>
     */
    private function weekdays(array $weeks, array $counts): array
    {
        $weekdays = array_fill(Buckets::MONDAY, Buckets::DAYS, 0);
        $events = $counts[BookingKind::Event->value] ?? [];
        $rentals = $counts[BookingKind::Rental->value] ?? [];
        foreach (array_slice($weeks, 0, self::WEEKS) as $first) {
            foreach (Buckets::week($first) as $day) {
                $number = Buckets::weekday($day);
                $weekdays[$number] = ($weekdays[$number] ?? 0) + ($events[$day] ?? 0) + ($rentals[$day] ?? 0);
            }
        }

        return $weekdays;
    }

    /**
     * The rooms of the month, the most used first.
     *
     * @return list<RoomUse>
     */
    private function rooms(ListReader $reader, string $today): array
    {
        [$first, $last] = Buckets::month($today);
        [$beforeFirst, $beforeLast] = Buckets::previousMonth($today);
        $thisMonth = $this->roomCounts($reader, $first, $last);
        $lastMonth = $this->roomCounts($reader, $beforeFirst, $beforeLast);

        $rooms = [];
        foreach ($thisMonth as $room => $bookings) {
            if ($bookings < 1) {
                continue;
            }
            $rooms[] = new RoomUse($room, $bookings, $lastMonth[$room] ?? 0);
        }
        usort($rooms, static function (RoomUse $one, RoomUse $other): int {
            if ($one->thisMonth !== $other->thisMonth) {
                return $other->thisMonth <=> $one->thisMonth;
            }
            if ($one->lastMonth !== $other->lastMonth) {
                return $other->lastMonth <=> $one->lastMonth;
            }

            return $one->room <=> $other->room;
        });

        return array_slice($rooms, 0, self::ROOMS);
    }

    /**
     * The bookings of every room in a span.
     *
     * @return array<int, int>
     */
    private function roomCounts(ListReader $reader, string $from, string $until): array
    {
        $definition = new ListDefinition([BookingKind::Event, BookingKind::Rental]);
        $view = new ListView($reader->person, from: $from, until: $until, cancelled: false);
        $rooms = [];
        foreach ($this->evaluation->statistic($definition, 'rooms', $view) as $tally) {
            if (! is_int($tally->value)) {
                continue;
            }
            $rooms[$tally->value] = $tally->bookings;
        }

        return $rooms;
    }

    /**
     * The bookings of one kind on the days of a week.
     *
     * @param  array<string, int>  $days
     * @param  list<string>  $week
     */
    private static function sum(array $days, array $week): int
    {
        $total = 0;
        foreach ($week as $day) {
            $total += $days[$day] ?? 0;
        }

        return $total;
    }

    /**
     * The bookings of every kind on the days of a week.
     *
     * @param  array<string, array<string, int>>  $counts
     * @param  list<string>  $week
     */
    private static function sumAll(array $counts, array $week): int
    {
        $total = 0;
        foreach ($counts as $days) {
            $total += self::sum($days, $week);
        }

        return $total;
    }

    /**
     * The bookings of every kind of a span.
     *
     * @param  array<string, array<string, int>>  $counts
     */
    private static function total(array $counts): int
    {
        $total = 0;
        foreach ($counts as $days) {
            $total += array_sum($days);
        }

        return $total;
    }

    /** The local day of the tenant now, YYYY-MM-DD. */
    private function today(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone($this->regional->current()->timeZone))->format('Y-m-d');
    }
}
