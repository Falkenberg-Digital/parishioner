<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\ResourceKind;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;

/**
 * The double-booking guard (ADR-0054): the rows of `booking_slots` that a booking holds, written in
 * the transaction that saves it. The unique key `WITHOUT OVERLAPS` refuses a second holder of a room or
 * piece of equipment; couplings are checked under locks on the room rows, read when the save runs.
 */
final readonly class SlotTable
{
    /** The error number of a broken unique key. */
    private const int DUPLICATE = 1062;

    public function __construct(private DatabaseManager $databases) {}

    /**
     * Gives the booking the rows of its span on the rooms and equipment it names, or frees them when
     * it holds none. Runs inside the transaction of the save; any conflict means it must roll back.
     *
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @return list<HardConflict>
     */
    public function hold(int $booking, bool $occupies, string $from, string $until, array $rooms, array $equipment): array
    {
        $this->release($booking);
        if (! $occupies || ($rooms === [] && $equipment === [])) {
            return [];
        }
        $couplings = $this->lock($rooms);
        $this->lockEquipment($equipment);

        $conflicts = [];
        foreach ([[ResourceKind::Room, $rooms], [ResourceKind::Equipment, $equipment]] as [$kind, $ids]) {
            // Every save claims in ascending order, so that two saves never wait for each other
            // crosswise; the conflicts are answered in the order the booking names its resources.
            $holders = [];
            $ascending = $ids;
            sort($ascending);
            foreach ($ascending as $id) {
                $holders[$id] = $this->claim($booking, $kind, $id, $from, $until);
            }
            foreach ($ids as $id) {
                if ($holders[$id] !== null) {
                    $conflicts[] = new HardConflict($kind, $id, $holders[$id]);
                }
            }
        }
        foreach ($rooms as $room) {
            foreach ($couplings as [$coupling, $blocking, $blocked]) {
                $other = match ($room) {
                    $blocking => $blocked,
                    $blocked => $blocking,
                    default => null,
                };
                if ($other === null || in_array($other, $rooms, true)) {
                    continue;
                }
                foreach ($this->holders($booking, ResourceKind::Room, $other, $from, $until) as $holder) {
                    $conflicts[] = new HardConflict(ResourceKind::Room, $room, $holder, $coupling);
                }
            }
        }

        return $conflicts;
    }

    /**
     * Locks, in ascending order, the rows of the rooms and of every room coupled to them in either
     * direction, and answers those couplings: identifier, blocking room, blocked room (ADR-0054 item
     * 3). A save calls it before it writes anything that refers to a room, because such a write takes
     * a shared lock on the room that two saves could otherwise not both raise.
     *
     * @param  list<int>  $rooms
     * @return list<array{int, int, int}>
     */
    public function lock(array $rooms): array
    {
        $couplings = $this->couplings($rooms);
        $locked = $rooms;
        foreach ($couplings as [, $blocking, $blocked]) {
            $locked[] = $blocking;
            $locked[] = $blocked;
        }
        $locked = array_values(array_unique($locked));
        sort($locked);
        if ($locked !== []) {
            $this->db()->table('rooms')->whereIn('id', $locked)->orderBy('id')->lockForUpdate()->pluck('id');
        }

        return $couplings;
    }

    /**
     * Locks, in ascending order, the rows of the pieces of equipment, so that two saves that claim
     * the same piece run one after the other.
     *
     * @param  list<int>  $equipment
     */
    private function lockEquipment(array $equipment): void
    {
        if ($equipment !== []) {
            $this->db()->table('equipment')->whereIn('id', $equipment)->orderBy('id')->lockForUpdate()->pluck('id');
        }
    }

    /** Frees every row of the booking. */
    public function release(int $booking): void
    {
        $this->db()->table('booking_slots')->where('booking_id', $booking)->delete();
    }

    /**
     * Writes the row of one resource, or answers the booking that holds it in the span.
     */
    private function claim(int $booking, ResourceKind $kind, int $id, string $from, string $until): ?int
    {
        try {
            $this->db()->table('booking_slots')->insert([
                'resource_kind' => $kind->value,
                'resource_id' => $id,
                'booking_id' => $booking,
                'starts_at' => $from,
                'ends_at' => $until,
            ]);

            return null;
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) !== self::DUPLICATE) {
                throw $exception;
            }
        }

        return $this->holders($booking, $kind, $id, $from, $until)[0] ?? 0;
    }

    /**
     * The other bookings that hold the resource in the span, read with a lock.
     *
     * @return list<int>
     */
    private function holders(int $booking, ResourceKind $kind, int $id, string $from, string $until): array
    {
        return array_values(array_map(static fn (mixed $holder): int => is_numeric($holder) ? (int) $holder : 0, $this->db()->table('booking_slots')
            ->where('resource_kind', $kind->value)
            ->where('resource_id', $id)
            ->where('booking_id', '!=', $booking)
            ->where('starts_at', '<', $until)
            ->where('ends_at', '>', $from)
            ->orderBy('starts_at')
            ->lockForUpdate()
            ->pluck('booking_id')
            ->all()));
    }

    /**
     * The couplings that touch the rooms, in either direction: identifier, blocking room, blocked room.
     *
     * @param  list<int>  $rooms
     * @return list<array{int, int, int}>
     */
    public function couplings(array $rooms): array
    {
        if ($rooms === []) {
            return [];
        }
        $rows = $this->db()->table('room_couplings')
            ->where(static fn (Builder $query): Builder => $query->whereIn('blocking_room_id', $rooms)->orWhereIn('blocked_room_id', $rooms))
            ->orderBy('id')
            ->get(['id', 'blocking_room_id', 'blocked_room_id'])
            ->all();

        return array_values(array_map(static fn (object $row): array => [
            is_numeric($row->id ?? null) ? (int) $row->id : 0,
            is_numeric($row->blocking_room_id ?? null) ? (int) $row->blocking_room_id : 0,
            is_numeric($row->blocked_room_id ?? null) ? (int) $row->blocked_room_id : 0,
        ], $rows));
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
