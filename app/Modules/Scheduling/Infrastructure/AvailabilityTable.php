<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\AvailabilityQuery;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Domain\Conflicts;
use App\Platform\Localisation\Regional;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;

/**
 * Availability from the stored bookings (ADR-0055 item 4): reads the bookings that could stand in
 * the way, then leaves the judgement to the Conflicts rules. Plain reads, no locks.
 */
final readonly class AvailabilityTable implements Availability
{
    private const string FORMAT = 'Y-m-d H:i:s';

    public function __construct(
        private DatabaseManager $databases,
        private SlotTable $slots,
        private Regional $regional,
    ) {}

    public function obstacles(AvailabilityQuery $query): array
    {
        if ($query->status === EventStatus::Cancelled || ($query->rooms === [] && $query->equipment === [])) {
            return [];
        }
        $zone = $this->regional->current()->timeZone;
        $couplings = $this->slots->couplings($query->rooms);
        $buffers = $this->buffers($query->rooms);
        $reach = max([0, ...array_merge(...array_values($buffers))]) + 1;
        $rooms = $query->rooms;
        foreach ($couplings as [, $blocking, $blocked]) {
            $rooms[] = $blocking;
            $rooms[] = $blocked;
        }
        $draft = [
            'id' => $query->excluding ?? 0,
            'holds' => BookingRules::occupies($query->kind->value, $query->status?->value),
            'from' => $query->from,
            'until' => $query->until,
            'rooms' => $query->rooms,
            'equipment' => $query->equipment,
        ];
        $others = $this->others(
            array_values(array_unique($rooms)),
            $query->equipment,
            $query->from->modify("-{$reach} days"),
            $query->until->modify("+{$reach} days"),
            $query->excluding,
        );

        return array_map(static fn (array $obstacle): Obstacle => new Obstacle(
            ObstacleType::from($obstacle['type']),
            ResourceKind::from($obstacle['resource']),
            $obstacle['id'],
            $obstacle['booking'],
            $obstacle['coupling'],
        ), Conflicts::of($draft, $others, $buffers, $couplings, $zone));
    }

    public function of(Booking $booking): array
    {
        $cancelled = $booking->rentalStatus !== null
            && $this->db()->table('rental_statuses')->where('id', $booking->rentalStatus)->where('default_key', CatalogDefaults::CANCELLED)->exists();

        return $this->obstacles(new AvailabilityQuery(
            $booking->startsAt,
            $booking->endsAt,
            $booking->rooms,
            $booking->equipment,
            $booking->kind,
            $cancelled ? EventStatus::Cancelled : $booking->status,
            $booking->id,
        ));
    }

    /**
     * @param  list<int>  $rooms
     * @return array<int, array{int, int}>
     */
    private function buffers(array $rooms): array
    {
        $buffers = [];
        foreach ($this->db()->table('rooms')->whereIn('id', $rooms)->get(['id', 'buffer_days_before', 'buffer_days_after'])->all() as $row) {
            $buffers[self::int($row->id ?? null)] = [self::int($row->buffer_days_before ?? null), self::int($row->buffer_days_after ?? null)];
        }

        return $buffers;
    }

    /**
     * The bookings near the span that name one of the rooms or pieces of equipment, without
     * cancelled events and rentals, deleted bookings and the booking being edited, in the order of their start.
     *
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @return list<array{id: int, holds: bool, from: DateTimeImmutable, until: DateTimeImmutable, rooms: list<int>, equipment: list<int>}>
     */
    private function others(array $rooms, array $equipment, DateTimeImmutable $from, DateTimeImmutable $until, ?int $excluding): array
    {
        $rows = $this->db()->table('bookings')
            ->whereNull('deleted_at')
            ->where(static fn (Builder $query): Builder => $query->whereNull('status')->orWhere('status', '!=', EventStatus::Cancelled->value))
            ->where(static fn (Builder $query): Builder => $query->whereNull('rental_status_id')->orWhereNotIn('rental_status_id', static fn (Builder $cancelled): Builder => $cancelled->select('id')->from('rental_statuses')->where('default_key', CatalogDefaults::CANCELLED)))
            ->when($excluding !== null, static fn (Builder $query): Builder => $query->where('id', '!=', $excluding))
            ->where('starts_at', '<', self::utc($until))
            ->where('ends_at', '>', self::utc($from))
            ->where(static fn (Builder $query): Builder => $query
                ->whereIn('id', static fn (Builder $links): Builder => $links->select('booking_id')->from('booking_rooms')->whereIn('room_id', $rooms))
                ->orWhereIn('id', static fn (Builder $links): Builder => $links->select('booking_id')->from('booking_equipment')->whereIn('equipment_id', $equipment)))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get(['id', 'kind', 'status', 'starts_at', 'ends_at'])
            ->all();
        $ids = array_map(static fn (object $row): int => self::int($row->id ?? null), $rows);
        $links = ['rooms' => [], 'equipment' => []];
        foreach ([['rooms', 'booking_rooms', 'room_id'], ['equipment', 'booking_equipment', 'equipment_id']] as [$key, $table, $column]) {
            foreach ($this->db()->table($table)->whereIn('booking_id', $ids)->orderBy($column)->get(['booking_id', $column])->all() as $link) {
                $links[$key][self::int($link->booking_id ?? null)][] = self::int($link->{$column} ?? null);
            }
        }

        return array_values(array_map(static function (object $row) use ($links): array {
            $id = self::int($row->id ?? null);

            return [
                'id' => $id,
                'holds' => BookingRules::occupies(is_string($row->kind ?? null) ? $row->kind : '', is_string($row->status ?? null) ? $row->status : null),
                'from' => self::instant($row->starts_at ?? null),
                'until' => self::instant($row->ends_at ?? null),
                'rooms' => $links['rooms'][$id] ?? [],
                'equipment' => $links['equipment'][$id] ?? [],
            ];
        }, $rows));
    }

    private static function utc(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(self::FORMAT, is_string($value) ? $value : '', new DateTimeZone('UTC'));
        if ($instant === false) {
            throw new InvalidArgumentException('A stored time is not readable.');
        }

        return $instant;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }
}
