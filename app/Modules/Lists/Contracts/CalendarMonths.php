<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The months of the calendar (FR-CAL-024, FR-CAL-035, ADR-0085 item 19): the days of the month that
 * holds a day, its name, and a move by whole months that starts from its first day, so that the
 * 31st never spills into the month after the next. Days are local days `YYYY-MM-DD`.
 */
final class CalendarMonths
{
    /** @return list<string> the days of the month that holds a day, in order */
    public static function days(string $day): array
    {
        $first = self::first($day);
        $count = (int) $first->format('t');
        $days = [];
        for ($offset = 0; $offset < $count; $offset++) {
            $days[] = $first->modify("+{$offset} days")->format('Y-m-d');
        }

        return $days;
    }

    /** @return list<string> the days of the year that holds a day, in order (FR-CAL-012) */
    public static function year(string $day): array
    {
        $year = self::first($day)->format('Y');
        $days = [];
        for ($month = 1; $month <= 12; $month++) {
            $days = [...$days, ...self::days(sprintf('%s-%02d-01', $year, $month))];
        }

        return $days;
    }

    /** @return array{year: int, month: int} */
    public static function named(string $day): array
    {
        $first = self::first($day);

        return ['year' => (int) $first->format('Y'), 'month' => (int) $first->format('n')];
    }

    /** The first day of the month a number of months after (or before) the month of a day. */
    public static function moved(string $day, int $months): string
    {
        return self::first($day)->modify(sprintf('%+d months', $months))->format('Y-m-d');
    }

    /**
     * A day moved by whole months: the same day of the month, or the last day of a shorter month,
     * so that 31 January moves to 28 or 29 February and not into March (FR-CAL-056).
     */
    public static function shifted(string $day, int $months): string
    {
        $target = self::first($day)->modify(sprintf('%+d months', $months));
        $number = min((int) substr($day, 8, 2), (int) $target->format('t'));

        return $target->format('Y-m-').sprintf('%02d', $number);
    }

    private static function first(string $day): DateTimeImmutable
    {
        if (! CalendarWeeks::isDay($day)) {
            throw new InvalidArgumentException('A day is written YYYY-MM-DD and exists.');
        }

        return new DateTimeImmutable(substr($day, 0, 8).'01', new DateTimeZone('UTC'));
    }
}
