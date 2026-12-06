<?php

declare(strict_types=1);

namespace App\Platform\Time;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Converts between instants and the wall times of an IANA time zone (NFR-I18N-007, NFR-I18N-009,
 * ADR-0038 item 5). A wall time in a gap moves forward by the length of the gap; a wall time that
 * occurs twice is the earlier of its two instants.
 */
final class Zones
{
    public const string WALL_TIME = 'Y-m-d H:i:s';

    /** @return list<string> the zones of the time zone database */
    public static function all(): array
    {
        return DateTimeZone::listIdentifiers();
    }

    public static function isKnown(string $zone): bool
    {
        return in_array($zone, self::all(), true);
    }

    /** The wall time of an instant in the zone, as `Y-m-d H:i:s`. */
    public static function wallTime(DateTimeImmutable $instant, string $zone): string
    {
        return $instant->setTimezone(self::zone($zone))->format(self::WALL_TIME);
    }

    /** The instant, in UTC, of a wall time `Y-m-d H:i:s` in the zone. */
    public static function instant(string $wallTime, string $zone): DateTimeImmutable
    {
        $tz = self::zone($zone);
        $asUtc = DateTimeImmutable::createFromFormat('!'.self::WALL_TIME, $wallTime, new DateTimeZone('UTC'));
        if ($asUtc === false || $asUtc->format(self::WALL_TIME) !== $wallTime) {
            throw new InvalidArgumentException("{$wallTime} is not a wall time.");
        }
        $seconds = $asUtc->getTimestamp();
        // The offsets in force within a day either side: the wall time can only be one of them.
        $offsets = [];
        foreach ($tz->getTransitions($seconds - 86_400, $seconds + 86_400) as $transition) {
            $offsets[] = $transition['offset'];
        }
        $candidates = [];
        foreach ($offsets as $offset) {
            $instant = $seconds - $offset;
            if ($tz->getOffset(new DateTimeImmutable("@{$instant}")) === $offset) {
                $candidates[] = $instant;
            }
        }
        // None fits: the clocks went forward over it, so read it with the offset from before the gap.
        $chosen = $candidates === [] ? $seconds - $offsets[0] : min($candidates);

        return new DateTimeImmutable("@{$chosen}");
    }

    private static function zone(string $zone): DateTimeZone
    {
        if (! self::isKnown($zone)) {
            throw new InvalidArgumentException("{$zone} is not a known time zone.");
        }

        return new DateTimeZone($zone);
    }
}
