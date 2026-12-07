<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The weeks of the calendar (NFR-I18N-010, ADR-0085 items 3 and 10): a week starts on the tenant's
 * first day of the week, and is named by the ISO week of its fourth day. Days are local days
 * `YYYY-MM-DD`; nothing here knows a zone or a time.
 */
final class CalendarWeeks
{
    /** The first and the last day the calendar opens (ADR-0085 item 19). */
    public const string FIRST_DAY = '2000-01-01';

    public const string LAST_DAY = '2099-12-31';

    /**
     * The seven days of the week that holds a day.
     *
     * @param  int  $weekStart  the first day of the week, 1 = Monday to 7 = Sunday
     * @return list<string>
     */
    public static function days(string $day, int $weekStart): array
    {
        if ($weekStart < 1 || $weekStart > 7) {
            throw new InvalidArgumentException('A week starts on a day from 1 to 7.');
        }
        $date = self::date($day);
        $back = ((int) $date->format('N') - $weekStart + 7) % 7;
        $first = $date->modify("-{$back} days");
        $days = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $days[] = $first->modify("+{$offset} days")->format('Y-m-d');
        }

        return $days;
    }

    /**
     * The ISO week of a day: its ISO week year and its number.
     *
     * @return array{year: int, week: int}
     */
    public static function iso(string $day): array
    {
        $date = self::date($day);

        return ['year' => (int) $date->format('o'), 'week' => (int) $date->format('W')];
    }

    /**
     * The ISO week that names the week of a day: the one of its fourth day.
     *
     * @return array{year: int, week: int}
     */
    public static function named(string $day, int $weekStart): array
    {
        return self::iso(self::days($day, $weekStart)[3]);
    }

    /** A day moved by whole days, weeks or years, as `+1 week` or `-1 year`. */
    public static function moved(string $day, string $by): string
    {
        return self::date($day)->modify($by)->format('Y-m-d');
    }

    /**
     * The day inside the range the calendar opens, and whether it had to be moved there.
     *
     * @return array{string, bool}
     */
    public static function within(string $day): array
    {
        $date = self::date($day)->format('Y-m-d');
        if ($date < self::FIRST_DAY) {
            return [self::FIRST_DAY, true];
        }
        if ($date > self::LAST_DAY) {
            return [self::LAST_DAY, true];
        }

        return [$date, false];
    }

    /** Whether a text is a local day that exists. */
    public static function isDay(string $text): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $text;
    }

    private static function date(string $day): DateTimeImmutable
    {
        if (! self::isDay($day)) {
            throw new InvalidArgumentException('A day is written YYYY-MM-DD and exists.');
        }

        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }
}
