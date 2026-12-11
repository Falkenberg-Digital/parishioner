<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The days and the spans the trends of the dashboard count (ADR-0108): everything is a local day
 * `YYYY-MM-DD`, a week runs seven days from the day it starts on, and a month is the calendar
 * month of a day.
 */
final class Buckets
{
    /** The number of the first day of the week; Sunday is 7. */
    public const int MONDAY = 1;

    /** The days of a week. */
    public const int DAYS = 7;

    /** A day moved by whole days. */
    public static function moved(string $day, int $days): string
    {
        return self::date($day)->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * The seven days of the week that starts on a day.
     *
     * @return list<string>
     */
    public static function week(string $first): array
    {
        $days = [];
        for ($offset = 0; $offset < self::DAYS; $offset++) {
            $days[] = self::moved($first, $offset);
        }

        return $days;
    }

    /** The number of the day of the week, 1 = Monday to 7 = Sunday. */
    public static function weekday(string $day): int
    {
        return (int) self::date($day)->format('N');
    }

    /**
     * The first and the last day of the month of a day.
     *
     * @return array{string, string}
     */
    public static function month(string $day): array
    {
        $date = self::date($day);

        return [
            $date->modify('first day of this month')->format('Y-m-d'),
            $date->modify('last day of this month')->format('Y-m-d'),
        ];
    }

    /**
     * The first and the last day of the month before the month of a day.
     *
     * @return array{string, string}
     */
    public static function previousMonth(string $day): array
    {
        $date = self::date($day)->modify('first day of last month');

        return [
            $date->format('Y-m-d'),
            $date->modify('last day of this month')->format('Y-m-d'),
        ];
    }

    private static function date(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }
}
