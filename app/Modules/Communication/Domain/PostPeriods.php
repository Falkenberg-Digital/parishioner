<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

use App\Platform\Time\Zones;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The publication period of a post as instants (FR-PUB-005 to FR-PUB-007, ADR-0099 items 2 and 3):
 * a start without a time is the beginning of its day in the tenant's zone, an end without a time
 * the end of its day, and a post without an end ends twelve months after its start (default of
 * OQ-097). Dates are `Y-m-d`, times `H:i` or null. The state of a post is answered from these
 * instants, its status and the clock.
 */
final class PostPeriods
{
    public const int MONTHS_WITHOUT_END = 12;

    public const string DRAFT = 'draft';

    public const string SCHEDULED = 'scheduled';

    public const string PUBLISHED = 'published';

    public const string ARCHIVED = 'archived';

    /** The first instant of the period. */
    public static function starts(string $date, ?string $time, string $zone): DateTimeImmutable
    {
        return Zones::instant($date.' '.($time ?? '00:00').':00', $zone);
    }

    /** The first instant after the period. */
    public static function ends(string $startDate, ?string $startTime, ?string $endDate, ?string $endTime, string $zone): DateTimeImmutable
    {
        if ($endDate === null) {
            $start = self::day($startDate);
            $day = $start->modify(sprintf('+%d months', self::MONTHS_WITHOUT_END));
            // The same day of the month twelve months later, or the last day of that month.
            if ($day->format('d') !== $start->format('d')) {
                $day = $day->modify('last day of previous month');
            }

            return Zones::instant($day->format('Y-m-d').' '.($startTime ?? '00:00').':00', $zone);
        }
        if ($endTime !== null) {
            return Zones::instant($endDate.' '.$endTime.':00', $zone);
        }

        return Zones::instant(self::day($endDate)->modify('+1 day')->format('Y-m-d').' 00:00:00', $zone);
    }

    /** Whether the end lies after the start: an end before the start, or at it, is refused (FR-PUB-005 criterion 1). */
    public static function ordered(string $startDate, ?string $startTime, ?string $endDate, ?string $endTime, string $zone): bool
    {
        return $endDate === null || self::ends($startDate, $startTime, $endDate, $endTime, $zone) > self::starts($startDate, $startTime, $zone);
    }

    /**
     * The state of a post with this stored status (`draft`, `finished`, `archived`) and period at
     * the moment `now`: one of the constants of this class.
     */
    public static function state(string $status, DateTimeImmutable $starts, DateTimeImmutable $ends, DateTimeImmutable $now): string
    {
        return match (true) {
            $status === 'draft' => self::DRAFT,
            $status === 'archived', $now >= $ends => self::ARCHIVED,
            $now < $starts => self::SCHEDULED,
            default => self::PUBLISHED,
        };
    }

    private static function day(string $date): DateTimeImmutable
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($day === false) {
            throw new InvalidArgumentException("{$date} is not a date.");
        }

        return $day;
    }
}
