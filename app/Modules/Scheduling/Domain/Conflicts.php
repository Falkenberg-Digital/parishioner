<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * What stands between a booking and its rooms and equipment (ADR-0054, ADR-0055): hard conflicts with
 * bookings that hold them, soft conflicts where a planned event is involved, and tight turnarounds
 * where a room's buffer days are not kept. Works on plain values; cancelled events and deleted
 * bookings are never passed in.
 *
 * @phpstan-type Span array{id: int, holds: bool, from: DateTimeImmutable, until: DateTimeImmutable, rooms: list<int>, equipment: list<int>}
 * @phpstan-type Obstacle array{type: string, resource: string, id: int, booking: int, coupling: ?int}
 */
final class Conflicts
{
    public const string TAKEN = 'taken';

    public const string COUPLED = 'coupled';

    public const string SOFT = 'soft';

    public const string TIGHT = 'tight';

    /**
     * Every obstacle of the draft, by resource of the draft in its order, then by the other bookings
     * in their order.
     *
     * @param  Span  $draft
     * @param  list<Span>  $others
     * @param  array<int, array{int, int}>  $buffers  days before and after, by room
     * @param  list<array{int, int, int}>  $couplings  identifier, blocking room, blocked room
     * @return list<Obstacle>
     */
    public static function of(array $draft, array $others, array $buffers, array $couplings, string $zone): array
    {
        $obstacles = [];
        foreach (['room' => $draft['rooms'], 'equipment' => $draft['equipment']] as $resource => $ids) {
            foreach ($ids as $id) {
                foreach ($others as $other) {
                    if ($other['id'] === $draft['id']) {
                        continue;
                    }
                    $obstacles = [...$obstacles, ...self::between($draft, $other, $resource, $id, $buffers, $couplings, $zone)];
                }
            }
        }

        return $obstacles;
    }

    /**
     * Whether two bookings of a room with the buffer days are a tight turnaround (ADR-0055 item 1).
     */
    public static function tight(DateTimeImmutable $aFrom, DateTimeImmutable $aUntil, DateTimeImmutable $bFrom, DateTimeImmutable $bUntil, int $before, int $after, string $zone): bool
    {
        if ($aFrom < $bUntil && $bFrom < $aUntil) {
            return false;
        }
        [$earlierUntil, $laterFrom] = $aUntil <= $bFrom ? [$aUntil, $bFrom] : [$bUntil, $aFrom];

        return $laterFrom < self::days($earlierUntil, $after, $zone) || $earlierUntil > self::days($laterFrom, -$before, $zone);
    }

    /**
     * @param  Span  $draft
     * @param  Span  $other
     * @param  array<int, array{int, int}>  $buffers
     * @param  list<array{int, int, int}>  $couplings
     * @return list<Obstacle>
     */
    private static function between(array $draft, array $other, string $resource, int $id, array $buffers, array $couplings, string $zone): array
    {
        $overlap = $draft['from'] < $other['until'] && $other['from'] < $draft['until'];
        $hard = $draft['holds'] && $other['holds'];
        $obstacle = static fn (string $type, ?int $coupling = null): array => ['type' => $type, 'resource' => $resource, 'id' => $id, 'booking' => $other['id'], 'coupling' => $coupling];
        $named = $resource === 'room' ? $other['rooms'] : $other['equipment'];
        if (in_array($id, $named, true)) {
            if ($overlap) {
                return [$obstacle($hard ? self::TAKEN : self::SOFT)];
            }
            if ($resource !== 'room' || ! isset($buffers[$id])) {
                return [];
            }
            [$before, $after] = $buffers[$id];

            return self::tight($draft['from'], $draft['until'], $other['from'], $other['until'], $before, $after, $zone) ? [$obstacle(self::TIGHT)] : [];
        }
        if (! $overlap || $resource !== 'room') {
            return [];
        }
        foreach ($couplings as [$coupling, $blocking, $blocked]) {
            $partner = match ($id) {
                $blocking => $blocked,
                $blocked => $blocking,
                default => null,
            };
            if ($partner !== null && in_array($partner, $other['rooms'], true) && ! in_array($partner, $draft['rooms'], true)) {
                return [$obstacle($hard ? self::COUPLED : self::SOFT, $coupling)];
            }
        }

        return [];
    }

    private static function days(DateTimeImmutable $instant, int $days, string $zone): DateTimeImmutable
    {
        return $instant->setTimezone(new DateTimeZone($zone))->modify(sprintf('%+d days', $days));
    }
}
