<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Adapters\Http\ResourceNames;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\AvailabilityQuery;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomGroupKind;
use App\Platform\Localisation\Regional;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The resources of the day-by-resource view (ADR-0085 item 20, FR-CAL-049 to FR-CAL-054): the groups
 * it offers, the columns of a group, the time in each column that no booking may take, and the open
 * conflicts of the bookings it shows.
 *
 * @phpstan-type Column array{key: string, kind: string, id: int, name: string, active: bool}
 */
final readonly class CalendarResources
{
    /** The minutes of a day's grid: a day of wall time, whatever the clocks do. */
    private const int DAY = 1440;

    public function __construct(
        private ResourceNames $resources,
        private Availability $availability,
        private Bookings $bookings,
        private BookingConflicts $conflicts,
        private Regional $regional,
    ) {}

    /**
     * Every active room group in its order, then the equipment group (FR-CAL-051).
     *
     * @return list<array{value: string, name: string}>
     */
    public function groups(): array
    {
        $offered = [];
        foreach ($this->resources->groups() as $group) {
            if ($group->kind === RoomGroupKind::Standard && $group->active && $group->name !== null) {
                $offered[] = ['value' => (string) $group->id, 'name' => $group->name];
            }
        }
        $equipment = __('calendar.group.equipment');
        $offered[] = ['value' => CalendarState::EQUIPMENT, 'name' => is_string($equipment) ? $equipment : CalendarState::EQUIPMENT];

        return $offered;
    }

    /**
     * The group the address asks for, or the first group when it asks for none or for one that
     * does not exist; and whether the group asked for was available (FR-CAL-050 criterion 4).
     *
     * @return array{string, bool}
     */
    public function chosen(int|string|null $asked): array
    {
        $offered = array_column($this->groups(), 'value');
        if ($asked !== null && in_array((string) $asked, $offered, true)) {
            return [(string) $asked, true];
        }

        return [$offered[0], $asked === null];
    }

    /**
     * The rooms of a room group in their order, or every piece of equipment. A resource that is
     * no longer active is offered too; the view leaves it out while it has no booking.
     *
     * @return list<Column>
     */
    public function columns(string $group): array
    {
        if ($group === CalendarState::EQUIPMENT) {
            return array_map(static fn ($piece): array => ['key' => "equipment:{$piece->id}", 'kind' => 'equipment', 'id' => $piece->id, 'name' => $piece->name, 'active' => $piece->active], $this->resources->equipment());
        }
        $rooms = array_values(array_filter($this->resources->rooms(), static fn ($room): bool => $room->groupId === (int) $group));

        return array_map(static fn ($room): array => ['key' => "room:{$room->id}", 'kind' => 'room', 'id' => $room->id, 'name' => $room->name, 'active' => $room->active], $rooms);
    }

    /**
     * What stands in the way of a new booking in each column of the day (FR-CAL-054 criteria 3 and
     * 4), from every booking, whether the reader sees it or not, by the minutes of the day's grid:
     * time `taken` by a booking of the resource or `coupled` through a booking of a coupled room,
     * which no booking may take; and `tight`, the whole day, when a booking of the room lies within
     * the room's buffer days, which a booking may take after a confirmation (ADR-0055 item 1).
     *
     * @param  list<Column>  $columns
     * @return array<string, list<array{booking: int, type: string, from: int, to: int}>>
     */
    public function unavailable(array $columns, string $day): array
    {
        $zone = new DateTimeZone($this->regional->current()->timeZone);
        $from = new DateTimeImmutable("{$day} 00:00", $zone);
        $until = $from->modify('+1 day');
        // One question per resource: a question for a room together with its coupled room would
        // leave the coupling out, as a booking of both rooms does not block itself.
        $obstacles = [];
        foreach ($columns as $column) {
            $query = $column['kind'] === 'room'
                ? new AvailabilityQuery($from, $until, [$column['id']])
                : new AvailabilityQuery($from, $until, [], [$column['id']]);
            foreach ($this->availability->obstacles($query) as $obstacle) {
                if ($obstacle->type !== ObstacleType::Soft) {
                    $obstacles[] = $obstacle;
                }
            }
        }
        $spans = [];
        foreach ($this->bookings->some(array_values(array_unique(array_map(static fn ($obstacle): int => $obstacle->booking, $obstacles)))) as $booking) {
            $spans[$booking->id] = [$booking->startsAt, $booking->endsAt];
        }
        $unavailable = [];
        foreach ($obstacles as $obstacle) {
            [$start, $end] = $spans[$obstacle->booking] ?? [$from, $until];
            $span = $obstacle->type !== ObstacleType::Tight;
            $unavailable[($obstacle->kind === ResourceKind::Equipment ? 'equipment' : 'room').":{$obstacle->resource}"][] = [
                'booking' => $obstacle->booking,
                'type' => $obstacle->type->value,
                'from' => $span && $start > $from ? self::minute($start, $zone) : 0,
                'to' => $span && $end < $until ? self::minute($end, $zone) : self::DAY,
            ];
        }

        return $unavailable;
    }

    /**
     * The kinds of the open conflicts of each booking (FR-CAL-053): `taken` (a double booking),
     * `coupled`, `soft` and `tight`, each once, in that order.
     *
     * @param  list<int>  $bookings
     * @return array<int, list<string>>
     */
    public function conflicts(array $bookings): array
    {
        $order = array_map(static fn (ObstacleType $type): string => $type->value, ObstacleType::cases());
        $found = [];
        foreach ($this->conflicts->openOf($bookings) as $record) {
            foreach ([$record->booking, $record->other] as $booking) {
                $found[$booking][$record->type->value] = true;
            }
        }
        $named = [];
        foreach ($bookings as $booking) {
            if (isset($found[$booking])) {
                $named[$booking] = array_values(array_filter($order, static fn (string $type): bool => isset($found[$booking][$type])));
            }
        }

        return $named;
    }

    /** The wall-clock minute of an instant on the day's grid. */
    private static function minute(DateTimeImmutable $instant, DateTimeZone $zone): int
    {
        $local = $instant->setTimezone($zone);

        return (int) $local->format('G') * 60 + (int) $local->format('i');
    }
}
