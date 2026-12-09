<?php

declare(strict_types=1);

namespace App\Modules\Communication\Domain;

use App\Platform\Time\Zones;
use DateTimeImmutable;

/**
 * The publication period of an event post, derived from its modes and its booking (FR-PUB-036,
 * FR-PUB-037, FR-PUB-039, ADR-0099 item 13). A start is immediate (the moment the post was first
 * finished, or the moment it is read while it never was), fixed, or a number of days before or
 * after the booking starts, at the booking's time of day in the tenant's zone. An end is the start
 * of the booking, its registration deadline (ADR-0104 item 4) or a fixed moment. Fixed bounds follow
 * the rules of every post (PostPeriods).
 */
final class EventPeriods
{
    public const string IMMEDIATE = 'immediate';

    public const string FIXED = 'fixed';

    public const string RELATIVE = 'relative_to_booking';

    public const string BOOKING_START = 'booking_start';

    public const string REGISTRATION_DEADLINE = 'registration_deadline';

    /** The most days a relative start may lie before or after the booking. */
    public const int OFFSET_DAYS = 365;

    /** Characters of the booking's description that stand in for an empty lead. */
    public const int LEAD_FROM_DESCRIPTION = 300;

    public static function starts(string $mode, ?string $date, ?string $time, int $offsetDays, DateTimeImmutable $bookingStart, ?DateTimeImmutable $firstFinished, DateTimeImmutable $now, string $zone): DateTimeImmutable
    {
        return match ($mode) {
            self::FIXED => PostPeriods::starts((string) $date, $time, $zone),
            self::RELATIVE => self::shifted($bookingStart, $offsetDays, $zone),
            default => $firstFinished ?? $now,
        };
    }

    /** The first instant after the period. */
    public static function ends(string $mode, ?string $date, ?string $time, DateTimeImmutable $bookingStart, string $zone, ?DateTimeImmutable $deadline = null): DateTimeImmutable
    {
        return match ($mode) {
            self::FIXED => PostPeriods::ends((string) $date, $time, $date, $time, $zone),
            self::REGISTRATION_DEADLINE => $deadline ?? $bookingStart,
            default => $bookingStart,
        };
    }

    /** The booking's start moved by whole calendar days in the tenant's zone, keeping its time of day. */
    public static function shifted(DateTimeImmutable $bookingStart, int $days, string $zone): DateTimeImmutable
    {
        $wall = Zones::wallTime($bookingStart, $zone);

        // The wall time read without a zone, so a day is a calendar day whatever the clocks do.
        return Zones::instant((new DateTimeImmutable($wall))->modify(sprintf('%+d days', $days))->format('Y-m-d H:i:s'), $zone);
    }

    /** The lead that stands in for an empty one: the first characters of the description (FR-PUB-035 criterion 2). */
    public static function lead(?string $description): string
    {
        return rtrim(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $description ?? '')), 0, self::LEAD_FROM_DESCRIPTION));
    }
}
