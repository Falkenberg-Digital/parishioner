<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\Absences\AbsentPersons;
use App\Adapters\Http\ResourceNames;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\WebPublication;
use App\Platform\Localisation\Regional;
use IntlDateFormatter;

/**
 * What the cells of a result show (FR-LST-012, FR-LST-051, ADR-0080 item 8): for each booking and
 * each column a text, an instant, a state or the title. Names are the ones the criteria offer; a
 * cell shows what the booking page shows the reader and nothing more.
 *
 * @phpstan-type Cell array{t: string, v: int|string, badges?: list<array{label: string, tone: string}>}
 */
final readonly class ListCells
{
    /** The attributes whose values the evaluation reads, because a booking does not carry them. */
    private const array READ = ['room_conflict', 'equipment_conflict', 'document_type', 'occurrence_position'];

    /** The tone of each state of a conflict; the label always goes with it (guardrail U3). */
    private const array TONES = ['hard' => 'danger', 'tight_turnaround' => 'warning', 'soft' => 'warning', 'none' => 'neutral'];

    public function __construct(
        private SearchChoices $choices,
        private ResourceNames $resources,
        private Accounts $accounts,
        private Bookings $bookings,
        private Regional $regional,
        private ListEvaluation $evaluation,
        private ListValues $values,
        private AbsentPersons $absent,
        private WebPublication $publication,
    ) {}

    /**
     * The cells of each booking, in the order of the columns.
     *
     * @param  list<Booking>  $bookings
     * @param  list<Criterion>  $columns  the entry of each column
     * @return array<int, list<Cell>> by booking
     */
    public function of(array $bookings, array $columns, int $account): array
    {
        $names = [];
        foreach ($this->choices->of($columns) as $set => $choices) {
            foreach ($choices as $choice) {
                $names[$set][$choice['value']] = $choice['label'];
            }
        }
        $attributes = array_map(static fn (Criterion $entry): string => $entry->name, $columns);
        $rooms = [];
        foreach (array_intersect($attributes, ['rooms', 'buildings', 'room_groups']) === [] ? [] : $this->resources->rooms() as $room) {
            $rooms[$room->id] = $room;
        }
        $persons = [];
        foreach (array_intersect($attributes, ['created_by', 'last_changed_by']) === [] ? [] : $this->accounts->all() as $known) {
            $persons[$known->id] = $known->personId;
        }
        $read = [];
        $labels = [];
        $ids = array_map(static fn (Booking $booking): int => $booking->id, $bookings);
        foreach ($columns as $entry) {
            if (in_array($entry->name, self::READ, true) && ! isset($read[$entry->name])) {
                $read[$entry->name] = $this->evaluation->values($entry->name, $ids);
                $labels[$entry->name] = $this->values->ordered($entry);
            }
        }
        /** @var array<int, bool> $internals */
        $internals = [];
        $sees = function (Booking $booking) use (&$internals, $account): bool {
            return $internals[$booking->id] ??= $this->bookings->access($booking, $account)->internal;
        };
        // The absent persons as this reader may know them (ADR-0095 item 6).
        $absent = [];
        if (in_array('assigned_person_absent', $attributes, true)) {
            $hidden = [];
            foreach ($bookings as $booking) {
                $hidden[$booking->id] = $booking->contactInternalOnly && ! $sees($booking);
            }
            $absent = $this->absent->of($bookings, $account, $hidden);
        }
        // The website publication state under the tenant's rule (ADR-0098 item 10).
        $published = in_array('web_publication', $attributes, true) ? $this->publication->states($bookings) : [];
        $weekday = new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::NONE, IntlDateFormatter::NONE, $this->regional->current()->timeZone, null, 'EEEE');
        $cells = [];
        foreach ($bookings as $booking) {
            $internal = in_array('internal_remarks', $attributes, true) || in_array('organizer', $attributes, true) || in_array('involved_persons', $attributes, true)
                ? $sees($booking)
                : false;
            $organizer = $booking->organizer !== null && (! $booking->contactInternalOnly || $internal) ? [$booking->organizer] : [];
            $named = static fn (string $set, array $ids): array => self::named($names[$set] ?? [], $ids);
            // A person in a row opens their card (FR-LST-060, ADR-0090).
            $people = static fn (array $ids): array => self::persons($names['person'] ?? [], array_values(array_filter($ids, is_int(...))));
            // The labels of the values the evaluation read for this booking, in the order it names them.
            $valued = static fn (string $attribute): array => array_values(array_intersect_key($labels[$attribute] ?? [], array_flip($read[$attribute][$booking->id] ?? [])));
            $states = static fn (string $attribute): array => ['t' => 'badges', 'v' => '', 'badges' => array_map(
                static fn (int|string $state): array => ['label' => $labels[$attribute][$state] ?? (string) $state, 'tone' => self::TONES[$state] ?? 'neutral'],
                $read[$attribute][$booking->id] ?? [],
            )];
            $text = static fn (?string $value): array => ['t' => 'text', 'v' => $value ?? ''];
            $flag = static fn (bool $value): array => ['t' => 'text', 'v' => self::word($value ? 'common.yes' : 'common.no')];
            $event = $booking->kind === BookingKind::Event;
            $minutes = intdiv($booking->endsAt->getTimestamp() - $booking->startsAt->getTimestamp(), 60);
            $row = [];
            foreach ($attributes as $attribute) {
                $row[] = match ($attribute) {
                    'start' => ['t' => 'instant', 'v' => $booking->startsAt->getTimestamp()],
                    'end' => ['t' => 'instant', 'v' => $booking->endsAt->getTimestamp()],
                    'created_at' => ['t' => 'instant', 'v' => $booking->createdAt->getTimestamp()],
                    'last_changed_at' => ['t' => 'instant', 'v' => $booking->lastChangedAt->getTimestamp()],
                    'registration_deadline' => $booking->registrationDeadline === null ? $text(null) : ['t' => 'instant', 'v' => $booking->registrationDeadline->getTimestamp()],
                    'title' => ['t' => 'title', 'v' => $booking->title],
                    'status' => $event ? ['t' => 'state', 'v' => ''] : $text(null),
                    'rental_status' => $booking->kind === BookingKind::Rental ? ['t' => 'state', 'v' => ''] : $text(null),
                    'room_conflict', 'equipment_conflict' => $states($attribute),
                    'document_type' => $text(implode(', ', $valued('document_type'))),
                    'occurrence_position' => $text(implode(', ', $valued('occurrence_position'))),
                    'room_approval_state' => $event || $booking->kind === BookingKind::Rental ? ['t' => 'approval', 'v' => $booking->roomApproval->value] : $text(null),
                    'equipment_approval_state' => $event || $booking->kind === BookingKind::Rental ? ['t' => 'approval', 'v' => $booking->equipmentApproval->value] : $text(null),
                    'duration' => $event ? $text(sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60)) : $text(null),
                    'weekday_of_start' => $text((string) $weekday->format($booking->startsAt)),
                    'booking_kind' => $text(self::word('bookings.kind.'.$booking->kind->value)),
                    'short_title' => $text($booking->shortTitle),
                    'topic' => $text($booking->topic),
                    'description' => $text($booking->description),
                    'internal_remarks' => $text($internal ? $booking->internalRemarks : null),
                    'internal_contact_only' => $event ? $flag($booking->contactInternalOnly) : $text(null),
                    'notice_board' => $event ? $flag($booking->publishNoticeBoard) : $text(null),
                    'local_press' => $event ? $flag($booking->publishLocalPress) : $text(null),
                    'organizer' => $people($organizer),
                    'contributors' => $people($booking->contributors),
                    'involved_persons' => $people([...$organizer, ...$booking->contributors, ...self::holders($booking->roles), ...self::holders($booking->services)]),
                    'assigned_role' => $named('role', self::entries($booking->roles)),
                    'role_assignment' => $text(implode(', ', array_map(
                        static fn (BookingAssignment $assignment): string => trim(($names['role'][$assignment->entry] ?? '').': '.($assignment->person === null ? self::word('lists.cell.open') : ($names['person'][$assignment->person] ?? '')), ': '),
                        $booking->roles,
                    ))),
                    'assigned_person_absent' => ['t' => 'text', 'v' => AbsentPersons::written($absent[$booking->id] ?? []), 'people' => array_map(
                        static fn (array $person): array => ['id' => $person['id'], 'name' => $person['name'], 'note' => implode(', ', $person['types'])],
                        $absent[$booking->id] ?? [],
                    )],
                    'service_kind' => $named('service', self::entries($booking->services)),
                    'service_responsible' => $people(self::holders($booking->services)),
                    'parishes' => $named('parish', $booking->parishes),
                    'rooms' => $text(implode(', ', array_map(static fn (int $id): string => isset($rooms[$id]) ? $rooms[$id]->shortCode : '', $booking->rooms))),
                    'buildings' => $named('building', array_map(static fn (int $id): int => isset($rooms[$id]) ? $rooms[$id]->buildingId : 0, $booking->rooms)),
                    'room_groups' => $named('room_group', array_map(static fn (int $id): int => isset($rooms[$id]) ? $rooms[$id]->groupId : 0, $booking->rooms)),
                    'equipment' => $named('equipment', $booking->equipment),
                    'renter' => $people($booking->renter === null ? [] : [$booking->renter]),
                    'registration_person' => $people($booking->registrationPerson === null ? [] : [$booking->registrationPerson]),
                    'blocked_reason' => $named('block_reason', $booking->blockReason === null ? [] : [$booking->blockReason]),
                    'publication_areas' => $named('publication_area', $booking->publicationAreas),
                    'print_channel' => $named('print_channel', $booking->printChannels),
                    'advertising_channel' => $named('advertising_channel', $booking->advertisingChannels),
                    'web_publication' => $event ? $text(isset($published[$booking->id]) ? self::word('bookings.web_publication.'.$published[$booking->id]->value) : null) : $text(null),
                    'series' => $named('series', $booking->series === null ? [] : [$booking->series]),
                    'created_by' => $people(isset($persons[$booking->createdBy]) ? [$persons[$booking->createdBy]] : []),
                    'last_changed_by' => $people(isset($persons[$booking->lastChangedBy]) ? [$persons[$booking->lastChangedBy]] : []),
                    default => $text(null),
                };
            }
            $cells[$booking->id] = $row;
        }

        return $cells;
    }

    /**
     * @param  list<BookingAssignment>  $assignments
     * @return list<int> the persons who hold them
     */
    private static function holders(array $assignments): array
    {
        $persons = [];
        foreach ($assignments as $assignment) {
            if ($assignment->person !== null) {
                $persons[] = $assignment->person;
            }
        }

        return $persons;
    }

    /**
     * @param  list<BookingAssignment>  $assignments
     * @return list<int> the catalog entries they name
     */
    private static function entries(array $assignments): array
    {
        return array_map(static fn (BookingAssignment $assignment): int => $assignment->entry, $assignments);
    }

    /**
     * The names of records, each once, in the order given; a record without a name is left out.
     *
     * @param  array<int|string, string>  $names
     * @param  array<mixed>  $ids
     * @return Cell
     */
    private static function named(array $names, array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (is_int($id) && isset($names[$id])) {
                $found[$id] = $names[$id];
            }
        }

        return ['t' => 'text', 'v' => implode(', ', $found)];
    }

    /**
     * The persons of a cell, as its text and each with its card.
     *
     * @param  array<int|string, string>  $names
     * @param  list<int|null>  $ids
     * @return array{t: string, v: string, people: list<array{id: int, name: string}>}
     */
    private static function persons(array $names, array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            if (is_int($id) && isset($names[$id])) {
                $found[$id] = $names[$id];
            }
        }

        return ['t' => 'text', 'v' => implode(', ', $found), 'people' => array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($found), array_values($found))];
    }

    private static function word(string $key): string
    {
        $text = __($key);

        return is_string($text) ? $text : $key;
    }
}
