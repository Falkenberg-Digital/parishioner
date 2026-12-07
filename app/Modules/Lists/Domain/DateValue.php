<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * A date value of a criterion (ADR-0077 item 4): a calendar day `YYYY-MM-DD`, a wall time
 * `YYYY-MM-DDTHH:MM`, or a day relative to today (`today`, `today+N`, `today-N`).
 */
final class DateValue
{
    /** The longest distance from today, in days. */
    public const int FARTHEST = 36_600;

    /**
     * The day and, for a wall time, the time of day a value names; null when it names none.
     *
     * @param  string  $today  the local day the evaluation runs on, YYYY-MM-DD
     * @return ?array{day: string, time: ?string}
     */
    public static function resolve(int|string $value, string $today): ?array
    {
        if (! is_string($value)) {
            return null;
        }
        if (preg_match('/^today(?:([+-])(\d{1,5}))?$/D', $value, $relative) === 1) {
            $days = (int) ($relative[2] ?? 0);
            if ($days > self::FARTHEST) {
                return null;
            }
            $sign = ($relative[1] ?? '+') === '-' ? '-' : '+';

            return ['day' => (new DateTimeImmutable($today, new DateTimeZone('UTC')))->modify("{$sign}{$days} days")->format('Y-m-d'), 'time' => null];
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?$/D', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }
        if (! isset($parts[4], $parts[5])) {
            return ['day' => $value, 'time' => null];
        }

        return (int) $parts[4] < 24 && (int) $parts[5] < 60 ? ['day' => substr($value, 0, 10), 'time' => "{$parts[4]}:{$parts[5]}"] : null;
    }

    /**
     * The first and the last minute a value covers, as `YYYY-MM-DD HH:MM`; a day covers all of it.
     *
     * @return ?array{string, string}
     */
    public static function span(int|string $value, string $today): ?array
    {
        $resolved = self::resolve($value, $today);
        if ($resolved === null) {
            return null;
        }

        return $resolved['time'] === null
            ? ["{$resolved['day']} 00:00", "{$resolved['day']} 23:59"]
            : ["{$resolved['day']} {$resolved['time']}", "{$resolved['day']} {$resolved['time']}"];
    }
}
