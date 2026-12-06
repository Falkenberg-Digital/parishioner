<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use DateTimeImmutable;

/**
 * The rules of the conflict trace (FR-BKG-035, ADR-0069): how a conflict between two bookings is
 * named whichever of them is saved, which time span it covers, which records a save opens and
 * resolves, and what a resolution is called. Works on plain values.
 *
 * @phpstan-type Pair array{type: string, kind: string, booking: int, other: int, resource: int, otherResource: int}
 */
final class ConflictTraceRules
{
    public const string CHANGED_TIME = 'changed_time';

    public const string CHANGED_RESOURCE = 'changed_resource';

    public const string CANCELLED = 'cancelled';

    public const string REMOVED_BLOCKED_PERIOD = 'removed_blocked_period';

    public const string DELETED = 'deleted';

    public const string OTHER = 'other';

    public const int PERIOD_DEFAULT = 365;

    public const int PERIOD_MIN = 1;

    public const int PERIOD_MAX = 3650;

    /**
     * The conflict seen from the booking with the lower id, so that both bookings name it alike
     * (ADR-0069 item 1). `partner` is the room of the other booking when a coupling is the cause.
     *
     * @return Pair
     */
    public static function pair(string $type, string $kind, int $booking, int $resource, int $other, ?int $partner = null): array
    {
        $otherResource = $partner ?? $resource;

        return $booking < $other
            ? ['type' => $type, 'kind' => $kind, 'booking' => $booking, 'other' => $other, 'resource' => $resource, 'otherResource' => $otherResource]
            : ['type' => $type, 'kind' => $kind, 'booking' => $other, 'other' => $booking, 'resource' => $otherResource, 'otherResource' => $resource];
    }

    /** @param Pair $pair */
    public static function key(array $pair): string
    {
        return implode(':', [$pair['type'], $pair['kind'], $pair['booking'], $pair['other'], $pair['resource'], $pair['otherResource']]);
    }

    /**
     * The other room of a coupling, seen from one of its rooms, or null when the coupling is unknown.
     *
     * @param  list<array{int, int, int}>  $couplings  identifier, blocking room, blocked room
     */
    public static function partner(?int $coupling, int $room, array $couplings): ?int
    {
        foreach ($couplings as [$id, $blocking, $blocked]) {
            if ($id === $coupling) {
                return $blocking === $room ? $blocked : $blocking;
            }
        }

        return null;
    }

    /**
     * The time span of a conflict: the overlap of the two bookings, or the time between them for a
     * tight turnaround (ADR-0069 item 1).
     *
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public static function span(DateTimeImmutable $aFrom, DateTimeImmutable $aUntil, DateTimeImmutable $bFrom, DateTimeImmutable $bUntil): array
    {
        if ($aFrom < $bUntil && $bFrom < $aUntil) {
            return [max($aFrom, $bFrom), min($aUntil, $bUntil)];
        }

        return $aUntil <= $bFrom ? [$aUntil, $bFrom] : [$bUntil, $aFrom];
    }

    /**
     * The keys a save opens and the keys it resolves (ADR-0069 item 2).
     *
     * @param  list<string>  $open  the keys of the booking's open records
     * @param  list<string>  $current  the keys of its obstacles after the save
     * @return array{opened: list<string>, resolved: list<string>}
     */
    public static function step(array $open, array $current): array
    {
        $current = array_values(array_unique($current));

        return [
            'opened' => array_values(array_diff($current, $open)),
            'resolved' => array_values(array_diff($open, $current)),
        ];
    }

    /**
     * What a resolution is called, the first that applies (ADR-0069 item 3).
     *
     * @param  bool  $named  the changed booking still names the resource of the conflict
     * @param  list<string>  $changed  the fields the save changed: start, end, rooms, equipment
     */
    public static function resolution(bool $deleted, bool $blockedPeriod, bool $cancelled, bool $named, array $changed): string
    {
        return match (true) {
            $deleted => $blockedPeriod ? self::REMOVED_BLOCKED_PERIOD : self::DELETED,
            $cancelled => self::CANCELLED,
            ! $named => self::CHANGED_RESOURCE,
            array_intersect(['start', 'end'], $changed) !== [] => self::CHANGED_TIME,
            default => self::OTHER,
        };
    }

    /** The period in days a tenant may set, or the default when the stored value is not one (ADR-0069 item 6). */
    public static function period(?string $stored): int
    {
        return self::validPeriod($stored) ? (int) $stored : self::PERIOD_DEFAULT;
    }

    public static function validPeriod(int|string|null $days): bool
    {
        return $days !== null && preg_match('/^[0-9]{1,4}$/', (string) $days) === 1 && (int) $days >= self::PERIOD_MIN && (int) $days <= self::PERIOD_MAX;
    }

    /**
     * The states of the conflicts of one booking as the list criteria read them: `open`, `resolved`
     * or both (ADR-0069 item 6).
     *
     * @param  list<bool>  $resolved  per record, whether it is resolved
     * @return list<string>
     */
    public static function states(array $resolved): array
    {
        return array_values(array_filter([
            in_array(false, $resolved, true) ? 'open' : null,
            in_array(true, $resolved, true) ? 'resolved' : null,
        ]));
    }
}
