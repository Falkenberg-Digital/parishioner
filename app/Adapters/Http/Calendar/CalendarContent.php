<?php

declare(strict_types=1);

namespace App\Adapters\Http\Calendar;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\CriterionLabels;
use App\Adapters\Http\Lists\ListColours;
use App\Adapters\Http\ResourceNames;
use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDays;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\People\Contracts\AbsenceEntry;
use App\Modules\People\Contracts\Absences;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentSummary;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\RoomSummary;
use App\Platform\Localisation\Regional;
use Collator;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * What a calendar view shows for its days (ADR-0085 items 6 to 9, 14 and 15): the bookings of its
 * list that occupy them, with their local times, colours and parts; the calendar day entries; the
 * absences of the chosen staff groups; and the hours a change of the clocks takes or repeats.
 *
 * @phpstan-type Moment array{day: string, minute: int, at: int, offset: ?string}
 */
final readonly class CalendarContent
{
    /** The most bookings one view shows (ADR-0085 item 8). */
    public const int LIMIT = 1000;

    public function __construct(
        private ListEvaluation $evaluation,
        private ListDefinitions $definitions,
        private CriteriaCatalog $catalog,
        private CriterionLabels $labels,
        private ListColours $colours,
        private Bookings $bookings,
        private ResourceNames $resources,
        private CalendarDays $calendarDays,
        private Parishes $parishes,
        private Absences $absences,
        private Regional $regional,
        private BookingCatalogs $catalogs,
        private CatalogNames $catalogNames,
    ) {}

    /**
     * The bookings of a definition that occupy the days from the first to the last, at most
     * `LIMIT` of them by start, with the colour rule and the day up to which the view is complete.
     *
     * @return array{total: int, complete: ?string, colour: ?array{attribute: string, label: string, legend: list<array{token: int, label: string}>}, uncoloured: bool, colours: list<array{name: string, label: string}>, storedColour: string, bookings: list<array<string, mixed>>}
     */
    public function bookings(ListDefinition $definition, ListReader $reader, CalendarState $state, string $first, string $last): array
    {
        $entries = [];
        foreach ($this->catalog->entries() as $entry) {
            $entries[$entry->name] = $entry;
        }
        $offered = array_values(array_filter($this->definitions->colours(), static fn (string $rule): bool => ($entries[$rule] ?? null)?->active === true));
        if ($state->colour !== '' && ! in_array($state->colour, [ListDefinition::DEFAULT_COLOUR, ...$this->definitions->colours(), ListColours::SERIES_MEMBER], true)) {
            // A colour rule that does not exist is invalid input (ADR-0081 item 4).
            throw new BadRequestHttpException;
        }
        $view = new ListView($reader->person, [new ListSort('start')], [], true, null, $state->parish, null, null, [$first, $last], $state->cancelled);
        $total = $this->evaluation->count($definition, $view);
        $found = $this->bookings->some($this->evaluation->page($definition, 0, self::LIMIT, $view));
        $ids = array_map(static fn (Booking $booking): int => $booking->id, $found);
        $durations = static function () use ($found): array {
            $minutes = array_values(array_unique(array_map(static fn (Booking $booking): int => intdiv($booking->endsAt->getTimestamp() - $booking->startsAt->getTimestamp(), 60), $found)));
            sort($minutes);

            return $minutes;
        };
        $colour = $this->colours->of($definition, $entries, $ids, $durations, $state->colour);
        $rooms = [];
        foreach ($this->resources->rooms() as $room) {
            $rooms[$room->id] = $room->name;
        }
        $reasons = [];
        if (array_filter($found, static fn (Booking $booking): bool => $booking->blockReason !== null) !== []) {
            foreach ($this->catalogs->entries(CatalogKind::BlockReason) as $entry) {
                $reasons[$entry->id] = $this->catalogNames->of($entry);
            }
        }
        $zone = $this->zone();
        $shown = [];
        foreach ($found as $booking) {
            $shown[] = [
                'id' => $booking->id,
                'title' => $booking->title,
                'kind' => $booking->kind->value,
                'status' => $booking->status?->value,
                'cancelled' => $booking->status === EventStatus::Cancelled,
                'start' => self::moment($booking->startsAt, $zone),
                'end' => self::moment($booking->endsAt, $zone),
                'rooms' => array_values(array_filter(array_map(static fn (int $id): ?string => $rooms[$id] ?? null, $booking->rooms), is_string(...))),
                'resources' => [...array_map(static fn (int $id): string => "room:{$id}", $booking->rooms), ...array_map(static fn (int $id): string => "equipment:{$id}", $booking->equipment)],
                'equipment' => $booking->equipment !== [],
                'colour' => $colour['rows'][$booking->id] ?? null,
                'mine' => self::involves($booking, $reader->person),
                'roomApproval' => $booking->rooms === [] ? null : $booking->roomApproval->value,
                'equipmentApproval' => $booking->equipment === [] ? null : $booking->equipmentApproval->value,
                // The reason of a blocked period, which the day-by-resource view names (FR-CAL-053).
                'reason' => $booking->blockReason === null ? null : ($reasons[$booking->blockReason] ?? null),
            ];
        }
        $cut = $total > count($found) && $found !== [];

        return [
            'total' => $total,
            // The last day whose bookings are all shown: the one before the start of the first left out.
            'complete' => $cut ? self::dayBefore(self::moment($found[count($found) - 1]->startsAt, $zone)['day']) : null,
            'colour' => $colour === null ? null : ['attribute' => $colour['attribute'], 'label' => $colour['label'], 'legend' => $colour['legend']],
            'uncoloured' => $colour === null,
            'colours' => [
                ['name' => ListDefinition::DEFAULT_COLOUR, 'label' => self::word('lists.colour.default')],
                ...array_map(fn (string $rule): array => ['name' => $rule, 'label' => $this->labels->of($entries[$rule])], $offered),
                ...(($entries['series'] ?? null)?->active === true ? [['name' => ListColours::SERIES_MEMBER, 'label' => self::word('lists.colour.series_member')]] : []),
            ],
            'storedColour' => $definition->colour,
            'bookings' => $shown,
        ];
    }

    /**
     * The rows of the month view by resource (FR-CAL-029, default of OQ-055): every room, ordered by
     * its room group and then by name, then every piece of equipment by name. A resource that is no
     * longer active is offered too, so that a booking in it is not lost; the view leaves it out
     * while it has no booking.
     *
     * @return list<array{key: string, kind: string, name: string, group: ?string, active: bool}>
     */
    public function resources(): array
    {
        $collator = new Collator(app()->getLocale());
        $groups = [];
        foreach ($this->resources->groups() as $position => $group) {
            $groups[$group->id] = [$position, $group->name];
        }
        $rooms = $this->resources->rooms();
        usort($rooms, static function (RoomSummary $a, RoomSummary $b) use ($groups, $collator): int {
            $byGroup = ($groups[$a->groupId][0] ?? PHP_INT_MAX) <=> ($groups[$b->groupId][0] ?? PHP_INT_MAX);

            return $byGroup !== 0 ? $byGroup : (int) $collator->compare($a->name, $b->name);
        });
        $equipment = $this->resources->equipment();
        usort($equipment, static fn (EquipmentSummary $a, EquipmentSummary $b): int => (int) $collator->compare($a->name, $b->name));

        return [
            ...array_map(static fn (RoomSummary $room): array => ['key' => "room:{$room->id}", 'kind' => 'room', 'name' => $room->name, 'group' => $groups[$room->groupId][1] ?? null, 'active' => $room->active], $rooms),
            ...array_map(static fn (EquipmentSummary $piece): array => ['key' => "equipment:{$piece->id}", 'kind' => 'equipment', 'name' => $piece->name, 'group' => null, 'active' => $piece->active], $equipment),
        ];
    }

    /**
     * The calendar day entries of the kinds asked for on the days, for the parish or for every
     * parish (ADR-0067 item 3), by day, each with the value colour of its kind (ADR-0088 item 4).
     *
     * @param  list<string>  $days
     * @param  list<CalendarDayKind>  $kinds
     * @return array<string, list<array{kind: string, label: string, token: int}>>
     */
    public function entries(array $days, array $kinds, ?int $parish): array
    {
        $parishes = $parish === null ? array_map(static fn ($summary): int => $summary->id, $this->parishes->all()) : [$parish];
        $tokens = $this->dayColours();
        $entries = [];
        foreach ($kinds as $kind) {
            if ($kind->isPrintDate()) {
                continue;
            }
            foreach ($this->calendarDays->labels($days, [$kind], $parishes) as $day => $labels) {
                foreach ($labels as $label) {
                    $entries[$day][] = ['kind' => $kind->value, 'label' => $label, 'token' => $tokens[$kind->value] ?? 0];
                }
            }
        }
        // A print channel date names its channel before its label (ADR-0098 item 6).
        $printKinds = array_values(array_filter($kinds, static fn (CalendarDayKind $kind): bool => $kind->isPrintDate()));
        $channels = [];
        foreach ($printKinds === [] ? [] : $this->catalogs->entries(CatalogKind::PrintChannel) as $channel) {
            $channels[$channel->id] = $this->catalogNames->of($channel);
        }
        foreach ($this->calendarDays->on($days, $printKinds, []) as $entry) {
            $label = ($channels[$entry->printChannel ?? 0] ?? '').': '.$entry->label;
            if (! in_array($label, array_column(array_filter($entries[$entry->day] ?? [], static fn (array $shown): bool => $shown['kind'] === $entry->kind->value), 'label'), true)) {
                $entries[$entry->day][] = ['kind' => $entry->kind->value, 'label' => $label, 'token' => $tokens[$entry->kind->value] ?? 0];
            }
        }

        return $entries;
    }

    /**
     * The staff groups offered, those shown, and the absences of the shown ones that touch the days,
     * once per group of a person or, de-duplicated, once (FR-CAL-038, FR-CAL-044, FR-CAL-046).
     *
     * @param  ?list<int>  $asked  the groups of the address; null for the reader's own (default of OQ-053)
     * @return array{offered: list<array{id: int, name: string}>, shown: list<int>, rows: list<array{group: int, entries: list<array{absence: int, person: int, name: string, type: string, first: string, last: string}>}>}
     */
    public function absences(?array $asked, int $account, int $person, bool $dedupe, string $first, string $last): array
    {
        $offered = array_map(static fn ($group): array => ['id' => $group->id, 'name' => $group->name], $this->absences->groups($account));
        $known = array_column($offered, 'id');
        $shown = array_values(array_filter($asked ?? $this->absences->groupsOf($person), static fn (int $group): bool => in_array($group, $known, true)));
        $rows = [];
        foreach ($shown as $group) {
            $rows[$group] = ['group' => $group, 'entries' => []];
        }
        $seen = [];
        foreach ($shown === [] ? [] : $this->absences->during($shown, $first, $last, $account) as $entry) {
            // An absence is recorded per group (ADR-0093 item 4): the same person, type and days in
            // another group is the same absence to the reader.
            $same = $entry->person.'|'.$entry->type.'|'.$entry->first.'|'.$entry->last;
            if (! isset($rows[$entry->group]) || ($dedupe && isset($seen[$same]))) {
                continue;
            }
            $seen[$same] = true;
            $rows[$entry->group]['entries'][] = self::absence($entry);
        }

        return ['offered' => $offered, 'shown' => $shown, 'rows' => array_values($rows)];
    }

    /**
     * The hours of the days that the clocks skip or repeat (ADR-0085 item 9), by day: the first and
     * the minute after the last wall-clock minute concerned.
     *
     * @param  list<string>  $days
     * @return array<string, array{skipped?: array{int, int}, repeated?: array{int, int}}>
     */
    public function clockChanges(array $days): array
    {
        $zone = $this->zone();
        $changes = [];
        foreach ($days as $day) {
            $start = new DateTimeImmutable("{$day} 00:00", $zone);
            $end = $start->modify('+1 day');
            $transitions = $zone->getTransitions($start->getTimestamp() + 1, $end->getTimestamp() - 1);
            foreach (array_slice($transitions, 1) as $transition) {
                $before = $zone->getOffset((new DateTimeImmutable('@'.($transition['ts'] - 1))));
                $shift = intdiv($transition['offset'] - $before, 60);
                // The wall-clock minute at which the change happens, read with the offset before it.
                $wall = (new DateTimeImmutable('@'.$transition['ts']))->modify(sprintf('%+d seconds', $before));
                $minute = (int) $wall->format('G') * 60 + (int) $wall->format('i');
                if ($shift > 0) {
                    $changes[$day]['skipped'] = [$minute, $minute + $shift];
                } elseif ($shift < 0) {
                    $changes[$day]['repeated'] = [$minute + $shift, $minute];
                }
            }
        }

        return $changes;
    }

    /** @return array{absence: int, person: int, name: string, type: string, first: string, last: string} */
    private static function absence(AbsenceEntry $entry): array
    {
        return ['absence' => $entry->absence, 'person' => $entry->person, 'name' => $entry->name, 'type' => $entry->type, 'first' => $entry->first, 'last' => $entry->last];
    }

    /**
     * An instant as the calendar places it: its local day, its wall-clock minute of that day, the
     * instant in seconds, and the offset where the wall time occurs twice (ADR-0085 item 9).
     *
     * @return Moment
     */
    private static function moment(DateTimeImmutable $instant, DateTimeZone $zone): array
    {
        $local = $instant->setTimezone($zone);
        $seconds = $instant->getTimestamp();
        // A wall time that also occurs an hour earlier or later is in a repeated hour.
        $twice = false;
        foreach ([-3600, 3600] as $shift) {
            $other = (new DateTimeImmutable('@'.($seconds + $shift)))->setTimezone($zone);
            $twice = $twice || $other->format('Y-m-d H:i') === $local->format('Y-m-d H:i');
        }

        return [
            'day' => $local->format('Y-m-d'),
            'minute' => (int) $local->format('G') * 60 + (int) $local->format('i'),
            'at' => $seconds,
            'offset' => $twice ? 'UTC'.$local->format('P') : null,
        ];
    }

    private static function involves(Booking $booking, int $person): bool
    {
        $assigned = array_map(static fn (BookingAssignment $assignment): ?int => $assignment->person, [...$booking->roles, ...$booking->services]);

        return $booking->organizer === $person || in_array($person, $booking->contributors, true) || in_array($person, $assigned, true);
    }

    private static function dayBefore(string $day): string
    {
        return (new DateTimeImmutable($day, new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
    }

    private function zone(): DateTimeZone
    {
        return new DateTimeZone($this->regional->current()->timeZone);
    }

    /**
     * The value colour of each kind of calendar day entry the calendar offers (ADR-0088 item 3).
     *
     * @return array<int|string, int>
     */
    public function dayColours(): array
    {
        $entries = [];
        foreach ($this->catalog->entries() as $entry) {
            $entries[$entry->name] = $entry;
        }

        return $this->colours->dayKinds($entries, array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::cases()));
    }

    private static function word(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
