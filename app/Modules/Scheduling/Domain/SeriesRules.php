<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The series rule as calendar arithmetic (FR-SER-006, FR-SER-008, ADR-0058 items 3 and 4): dates in
 * whole days from the source's local date, and each occurrence at the source's wall times on its
 * date. Nothing here knows a time zone; the booking record turns wall times into instants. A
 * refusal is the value of a series problem of the contracts.
 */
final class SeriesRules
{
    public const int MAX_INTERVAL = 365;

    public const int MAX_DATES = 200;

    public const int MAX_YEARS = 2;

    private const string DATE = 'Y-m-d';

    /**
     * The dates a rule yields: the first date, then every `interval` days up to and including the
     * last date.
     *
     * @return list<string>|string
     */
    public static function dates(string $first, int $interval, string $last): array|string
    {
        $from = self::date($first);
        $until = self::date($last);
        if ($from === null) {
            return 'invalid_date';
        }
        if ($interval < 1 || $interval > self::MAX_INTERVAL) {
            return 'interval';
        }
        if ($until === null || $until <= $from) {
            return 'last_date';
        }
        if ($until > $from->modify('+'.self::MAX_YEARS.' years')) {
            return 'too_far';
        }
        $dates = [];
        for ($day = $from; $day <= $until; $day = $day->modify("+{$interval} days")) {
            if (count($dates) === self::MAX_DATES) {
                return 'too_many';
            }
            $dates[] = $day->format(self::DATE);
        }

        return $dates;
    }

    /**
     * The edited date list as it is generated (FR-SER-009): every entry a date, no date twice, at most
     * the limit; the order the user chose is kept.
     *
     * @param  list<string>  $dates
     * @return list<string>|string
     */
    public static function list(array $dates): array|string
    {
        if ($dates === []) {
            return 'no_dates';
        }
        if (count($dates) > self::MAX_DATES) {
            return 'too_many';
        }
        $checked = [];
        foreach ($dates as $date) {
            $day = self::date($date);
            if ($day === null) {
                return 'invalid_date';
            }
            $checked[] = $day->format(self::DATE);
        }

        return count(array_unique($checked)) === count($checked) ? $checked : 'duplicate_date';
    }

    /**
     * The dates of the rule the user removed from the list (FR-SER-021).
     *
     * @param  list<string>  $rule
     * @param  list<string>  $list
     * @param  list<string>  $skipped  the dates a holiday took out, which the user did not remove
     * @return list<string>
     */
    public static function removed(array $rule, array $list, array $skipped = []): array
    {
        return array_values(array_diff($rule, $list, $skipped));
    }

    /**
     * The dates of a rule without those that fall on a holiday, and the holidays that caused each
     * skip (FR-SER-007, ADR-0067 items 3 and 4): a date is skipped once, whatever number of holidays
     * it carries, and is reported once with all their names.
     *
     * @param  list<string>  $dates
     * @param  array<string, list<string>>  $holidays  the names of the holidays by date
     * @return array{list<string>, array<string, list<string>>} the dates kept and the dates skipped
     */
    public static function skip(array $dates, array $holidays): array
    {
        $kept = [];
        $skipped = [];
        foreach ($dates as $date) {
            $names = array_values(array_unique($holidays[$date] ?? []));
            if ($names === []) {
                $kept[] = $date;
            } else {
                $skipped[$date] = $names;
            }
        }

        return [$kept, $skipped];
    }

    /**
     * The wall times of an occurrence on a date: the source's start time on the date, and its end
     * time the same number of days later as at the source (ADR-0058 item 4).
     *
     * @param  string  $start  the source's start, `Y-m-d H:i`
     * @param  string  $end  the source's end, `Y-m-d H:i`
     * @return array{string, string}
     */
    public static function occurrence(string $date, string $start, string $end): array
    {
        $days = (int) self::day($start)->diff(self::day($end))->format('%r%a');
        $on = self::day($date);

        return [
            $on->format(self::DATE).' '.substr($start, 11, 5),
            $on->modify("+{$days} days")->format(self::DATE).' '.substr($end, 11, 5),
        ];
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!'.self::DATE, $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format(self::DATE) === $value ? $date : null;
    }

    private static function day(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable(substr($value, 0, 10), new DateTimeZone('UTC'));
    }
}
