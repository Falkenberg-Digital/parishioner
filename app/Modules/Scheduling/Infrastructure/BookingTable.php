<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\AvailabilityQuery;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAccess;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Domain\BookingRights;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Platform\Audit\AuditTrail;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * The booking record of the current tenant (ADR-0050) with the rights of ADR-0051 and the people,
 * tasks and flags of ADR-0052. A save checks every field, then the account's right to the booking as
 * it would be saved, and writes the row and its links in one transaction.
 *
 * @phpstan-type Assignment array{int, ?int, ?string}
 * @phpstan-type Links array{parishes: list<int>, rooms: list<int>, equipment: list<int>, contributors: list<int>, roles: list<Assignment>, services: list<Assignment>}
 */
final readonly class BookingTable implements Bookings
{
    private const string FORMAT = 'Y-m-d H:i:s';

    /** The link tables of plain identifiers: key, table, column. */
    private const array IDS = [
        ['parishes', 'booking_parishes', 'parish_id'],
        ['rooms', 'booking_rooms', 'room_id'],
        ['equipment', 'booking_equipment', 'equipment_id'],
        ['contributors', 'booking_contributors', 'person_id'],
    ];

    /** The tables of role assignments and services: key, table, column of the catalog entry. */
    private const array ASSIGNMENTS = [
        ['roles', 'booking_roles', 'role_id'],
        ['services', 'booking_services', 'service_id'],
    ];

    /** Every link table, in the order they are cleared. */
    private const array LINKS = [['booking_parishes'], ['booking_rooms'], ['booking_equipment'], ['booking_contributors'], ['booking_roles'], ['booking_services']];

    public function __construct(
        private DatabaseManager $databases,
        private Clock $clock,
        private AuditTrail $audit,
        private Parishes $parishes,
        private ResourceCatalog $resources,
        private People $people,
        private Permissions $permissions,
        private Accounts $accounts,
        private Regional $regional,
        private BookingCatalogs $catalogs,
        private SlotTable $slots,
        private Availability $availability,
        private ApprovalLedger $approvals,
    ) {}

    public function all(): array
    {
        $rows = $this->db()->table('bookings')->whereNull('deleted_at')->orderBy('starts_at')->orderBy('id')->get()->all();

        return $this->hydrate(array_values(array_map(static fn (object $row): array => get_object_vars($row), $rows)));
    }

    public function find(int $id): ?Booking
    {
        $row = $this->db()->table('bookings')->where('id', $id)->first();

        return $row === null ? null : $this->hydrate([get_object_vars($row)])[0];
    }

    public function create(BookingDraft $draft, int $account): int|BookingProblems
    {
        $values = $this->values($draft, $draft->kind, null);
        if ($values instanceof BookingProblems) {
            return $values;
        }
        [$row, $links] = $values;
        foreach ($links['parishes'] === [] ? [null] : $links['parishes'] as $parish) {
            if (! $this->permissions->allows($account, Permission::CreateBookings, $parish)) {
                return new BookingProblems(['parishes' => BookingProblem::NotPermitted]);
            }
        }

        $warnings = $this->warnings($draft->kind, $row, $links, null, $draft->confirmed);
        if ($warnings instanceof BookingProblems) {
            return $warnings;
        }

        try {
            return $this->db()->transaction(function () use ($row, $links, $account, $draft, $warnings): int {
                if (BookingRules::occupies($draft->kind->value, self::optional($row['status']))) {
                    $this->slots->lock($links['rooms']);
                }
                $now = $this->now();
                $id = self::int($this->db()->table('bookings')->insertGetId($row + [
                    'kind' => $draft->kind->value,
                    'created_by' => $account,
                    'created_at' => $now,
                    'last_changed_by' => $account,
                    'last_changed_at' => $now,
                ]));
                $this->link($id, $links);
                $this->approvals->start($id, $draft->kind, $links['rooms'], $links['equipment']);
                $this->guard($id, $draft->kind, $row, $links);
                $this->confirmed($id, $warnings);

                return $id;
            });
        } catch (SlotsTaken $taken) {
            return $taken->problems();
        }
    }

    public function update(int $id, BookingDraft $draft, int $account): ?BookingProblems
    {
        $current = $this->existing($id);
        $values = $this->values($draft, $current->kind, $current);
        if ($values instanceof BookingProblems) {
            return $values;
        }
        [$row, $links] = $values;
        $after = new Booking(
            $current->id, $current->kind, $current->title, $current->startsAt, $current->endsAt, null, null, null, null, null,
            self::optionalInt($row['organizer_person_id']), false, null, null, null, null, null, $links['parishes'], [], [],
            $current->createdBy, $current->createdAt, $current->lastChangedBy, $current->lastChangedAt,
        );
        if (! $this->access($current, $account)->edit || ! $this->access($after, $account)->edit) {
            return new BookingProblems(['parishes' => BookingProblem::NotPermitted]);
        }

        $moved = self::stamp($row) !== [$current->startsAt->format(self::FORMAT), $current->endsAt->format(self::FORMAT), $current->status?->value]
            || $current->rooms !== $links['rooms'] || $current->equipment !== $links['equipment'];
        $warnings = $moved ? $this->warnings($current->kind, $row, $links, $current->id, $draft->confirmed) : [];
        if ($warnings instanceof BookingProblems) {
            return $warnings;
        }

        try {
            $this->db()->transaction(function () use ($current, $row, $links, $account, $warnings): void {
                $this->save($current, $row, $links, $account);
                $this->confirmed($current->id, $warnings);
            });
        } catch (SlotsTaken $taken) {
            return $taken->problems();
        }

        return null;
    }

    /**
     * Writes the changed columns and links of a booking, moves its slots when its span, status, rooms
     * or equipment changed (ADR-0054 item 1), and resets its approvals as ADR-0056 item 5 says.
     *
     * @param  array<string, mixed>  $row
     * @param  Links  $links
     */
    private function save(Booking $current, array $row, array $links, int $account): void
    {
        $id = $current->id;
        if (BookingRules::occupies($current->kind->value, self::optional($row['status']))) {
            $this->slots->lock($links['rooms']);
        }
        $stored = get_object_vars($this->db()->table('bookings')->where('id', $id)->lockForUpdate()->first() ?? (object) []);
        $changed = array_filter($row, static fn (mixed $value, string $column): bool => self::differs($stored[$column] ?? null, $value), ARRAY_FILTER_USE_BOTH);
        $storedLinks = $this->linksOf($id);
        if ($changed === [] && $storedLinks === $links) {
            return;
        }
        $this->db()->table('bookings')->where('id', $id)->update($changed + [
            'last_changed_by' => $account,
            'last_changed_at' => $this->now(),
        ]);
        if ($storedLinks !== $links) {
            foreach (self::LINKS as [$table]) {
                $this->db()->table($table)->where('booking_id', $id)->delete();
            }
            $this->link($id, $links);
        }
        $moved = array_intersect_key($changed, ['starts_at' => true, 'ends_at' => true, 'status' => true]) !== [];
        if ($moved || $storedLinks['rooms'] !== $links['rooms'] || $storedLinks['equipment'] !== $links['equipment']) {
            $this->guard($id, $current->kind, $row, $links);
        }
        $this->approvals->follow($id, $current->kind, $links['rooms'], $links['equipment'], array_keys(array_filter([
            'start' => array_key_exists('starts_at', $changed),
            'end' => array_key_exists('ends_at', $changed),
            'rooms' => $storedLinks['rooms'] !== $links['rooms'],
            'equipment' => $storedLinks['equipment'] !== $links['equipment'],
        ])), $account);
    }

    /**
     * The soft conflicts and tight turnarounds of a save, when the draft confirms each of them, or the
     * refusal that lists them (FR-EVT-031, ADR-0055 item 5). A save with a hard conflict is left to
     * the guard, which refuses it.
     *
     * @param  array<string, mixed>  $row
     * @param  Links  $links
     * @param  list<string>  $confirmed
     * @return list<Obstacle>|BookingProblems
     */
    private function warnings(BookingKind $kind, array $row, array $links, ?int $excluding, array $confirmed): array|BookingProblems
    {
        $obstacles = $this->availability->obstacles(new AvailabilityQuery(
            self::instant($row['starts_at'] ?? null),
            self::instant($row['ends_at'] ?? null),
            $links['rooms'],
            $links['equipment'],
            $kind,
            EventStatus::tryFrom(self::text($row['status'] ?? null)),
            $excluding,
        ));
        $warnings = array_values(array_filter($obstacles, static fn (Obstacle $obstacle): bool => $obstacle->type->isWarning()));
        if (count($warnings) !== count($obstacles)) {
            return [];
        }
        $unconfirmed = array_filter($warnings, fn (Obstacle $obstacle): bool => ! in_array($obstacle->key(), $confirmed, true));

        return $unconfirmed === [] ? $warnings : new BookingProblems(['warnings' => BookingProblem::Unconfirmed], [], $warnings);
    }

    /**
     * Records who saved over which warnings (ADR-0055 item 5).
     *
     * @param  list<Obstacle>  $warnings
     */
    private function confirmed(int $id, array $warnings): void
    {
        if ($warnings !== []) {
            $this->audit->record('bookings.warnings-confirmed', 'booking', $id, null, ['warnings' => implode(', ', array_map(static fn (Obstacle $obstacle): string => $obstacle->key(), $warnings))]);
        }
    }

    /**
     * The start, end and status of a stored row.
     *
     * @param  array<string, mixed>  $row
     * @return array{string, string, ?string}
     */
    private static function stamp(array $row): array
    {
        return [self::text($row['starts_at'] ?? null), self::text($row['ends_at'] ?? null), self::optional($row['status'] ?? null)];
    }

    /**
     * Gives the booking its slots, or rolls the save back with every hard conflict (FR-BKG-014).
     *
     * @param  array<string, mixed>  $row
     * @param  Links  $links
     */
    private function guard(int $id, BookingKind $kind, array $row, array $links): void
    {
        $conflicts = $this->slots->hold(
            $id,
            BookingRules::occupies($kind->value, self::optional($row['status'] ?? null)),
            self::text($row['starts_at'] ?? null),
            self::text($row['ends_at'] ?? null),
            $links['rooms'],
            $links['equipment'],
        );
        if ($conflicts !== []) {
            throw new SlotsTaken($conflicts);
        }
    }

    public function delete(int $id, int $account): bool
    {
        $booking = $this->existing($id);
        if (! $this->access($booking, $account)->delete) {
            return false;
        }

        return $this->db()->transaction(function () use ($booking, $account): bool {
            $marked = $this->db()->table('bookings')->where('id', $booking->id)->whereNull('deleted_at')->update([
                'deleted_by' => $account,
                'deleted_at' => $this->now(),
            ]);
            if ($marked === 1) {
                $this->slots->release($booking->id);
                $this->audit->record('bookings.booking-deleted', 'booking', $booking->id, ['title' => $booking->title, 'kind' => $booking->kind->value]);
            }

            return true;
        });
    }

    public function access(Booking $booking, int $account): BookingAccess
    {
        $reaches = fn (Permission $permission): bool => $this->reaches($account, $permission, $booking->parishes);
        $person = $this->accounts->find($account)?->personId;
        $own = $booking->createdBy === $account || ($booking->organizer !== null && $booking->organizer === $person);
        $edit = $booking->deletedAt === null && BookingRights::mayEdit(
            $booking->kind === BookingKind::Event,
            $own,
            $reaches(Permission::EditOwnBookings),
            $this->permissions->allows($account, Permission::EditAllBookings),
            $reaches(Permission::EditAllBookings),
        );

        return new BookingAccess(
            $edit,
            $booking->deletedAt === null && $reaches(Permission::DeleteBookings),
            $edit || $this->permissions->allows($account, Permission::AdministerTenant),
            $edit ? null : ($own ? Permission::EditOwnBookings : Permission::EditAllBookings),
        );
    }

    public function mayCreate(int $account): bool
    {
        if ($this->permissions->allows($account, Permission::CreateBookings)) {
            return true;
        }
        foreach ($this->parishes->all() as $parish) {
            if ($parish->active && $this->permissions->allows($account, Permission::CreateBookings, $parish->id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The stored values and links of a draft, or every problem it has (ADR-0050 items 4 to 6,
     * ADR-0051 item 7, ADR-0052).
     *
     * @return array{array<string, mixed>, Links}|BookingProblems
     */
    private function values(BookingDraft $draft, BookingKind $kind, ?Booking $current): array|BookingProblems
    {
        $problems = [];
        $text = static function (string $field, string|false|null $value, bool $required) use (&$problems): ?string {
            if ($value === false) {
                $problems[$field] = BookingProblem::TooLong;
            } elseif ($value === null && $required) {
                $problems[$field] = BookingProblem::Required;
            }

            return is_string($value) ? $value : null;
        };
        $event = $kind === BookingKind::Event;
        $rental = $kind === BookingKind::Rental;
        $blocked = $kind === BookingKind::BlockedPeriod;
        $row = [
            'title' => $text('title', BookingRules::line($draft->title, BookingRules::TITLE_LENGTH), true),
            'short_title' => $text('short_title', BookingRules::line($draft->shortTitle, BookingRules::SHORT_TITLE_LENGTH), false),
            'topic' => $text('topic', BookingRules::line($draft->topic, BookingRules::TOPIC_LENGTH), false),
            'description' => $text('description', BookingRules::text($draft->description, BookingRules::DESCRIPTION_LENGTH), false),
            'internal_remarks' => $text('internal_remarks', BookingRules::text($draft->internalRemarks, BookingRules::REMARKS_LENGTH), false),
            'status' => $event ? ($draft->status ?? EventStatus::Confirmed)->value : null,
            'organizer_person_id' => $event ? $draft->organizer : null,
            'contact_internal_only' => $event && $draft->contactInternalOnly,
            'rental_status' => $rental ? $draft->rentalStatus?->value : null,
            'external_party_name' => $rental ? $text('external_party_name', BookingRules::line($draft->externalPartyName, BookingRules::PARTY_NAME_LENGTH), false) : null,
            'external_party_contact' => $rental ? $text('external_party_contact', BookingRules::text($draft->externalPartyContact, BookingRules::PARTY_CONTACT_LENGTH), false) : null,
            'block_reason' => $blocked ? $draft->blockReason?->value : null,
            'block_note' => $blocked ? $text('block_note', BookingRules::text($draft->blockNote, BookingRules::BLOCK_NOTE_LENGTH), false) : null,
            'publish_website' => ! $blocked && $draft->publishWebsite,
            'publish_local_press' => ! $blocked && $draft->publishLocalPress,
            'publish_notice_board' => ! $blocked && $draft->publishNoticeBoard,
        ];
        $span = BookingRules::span($draft->start, $draft->end, $draft->durationMinutes, $this->regional->current()->timeZone);
        $from = $span[0] ?? null;
        $until = $span[1] ?? null;
        if ($from instanceof DateTimeImmutable && $until instanceof DateTimeImmutable) {
            $row['starts_at'] = $from->format(self::FORMAT);
            $row['ends_at'] = $until->format(self::FORMAT);
        } else {
            foreach ($span as $field => $problem) {
                $problems[(string) $field] = BookingProblem::from(is_string($problem) ? $problem : '');
            }
        }
        if ($event && $draft->organizer === null) {
            $problems['organizer'] = BookingProblem::Required;
        } elseif ($event && $draft->organizer !== $current?->organizer && $this->people->displayName($draft->organizer) === null) {
            $problems['organizer'] = BookingProblem::UnknownPerson;
        }
        if ($rental && $draft->rentalStatus === null) {
            $problems['rental_status'] = BookingProblem::Required;
        }
        if ($blocked && $draft->blockReason === null) {
            $problems['block_reason'] = BookingProblem::Required;
        }
        $links = [
            'parishes' => self::ids($draft->parishes),
            'rooms' => self::ids($draft->rooms),
            'equipment' => self::ids($draft->equipment),
            'contributors' => $event ? self::ids($draft->contributors) : [],
            'roles' => [],
            'services' => [],
        ];
        if ($event) {
            [$links['roles'], $roleProblem] = $this->assignments($draft->roles, CatalogKind::Role, BookingRules::ROLE_NOTE_LENGTH, $current === null ? [] : $current->roles);
            [$links['services'], $serviceProblem] = $this->assignments($draft->services, CatalogKind::Service, BookingRules::SERVICE_NOTE_LENGTH, $current === null ? [] : $current->services);
            $problems += array_filter(['roles' => $roleProblem, 'services' => $serviceProblem]);
            if ($roleProblem === null && BookingRules::repeats(array_map(static fn (array $role): array => [$role[0], $role[1]], $links['roles']))) {
                $problems['roles'] = BookingProblem::DuplicateAssignment;
            }
            $problems += $this->personProblems($links['contributors'], $current === null ? [] : $current->contributors);
        }
        $problems += $this->parishProblems($links['parishes'], $current === null ? [] : $current->parishes, ! $blocked);
        $problems += $this->resourceProblems($links['rooms'], $links['equipment'], $current, $blocked);

        if ($problems === []) {
            return [$row, $links];
        }

        return new BookingProblems($problems);
    }

    /**
     * The role assignments or services of a draft as they are stored, and the first problem of one
     * of them: an unknown entry or person, an inactive entry the booking did not hold, a note too
     * long (ADR-0052 items 2 to 5).
     *
     * @param  list<BookingAssignment>  $given
     * @param  list<BookingAssignment>  $held
     * @return array{list<Assignment>, ?BookingProblem}
     */
    private function assignments(array $given, CatalogKind $kind, int $limit, array $held): array
    {
        $entries = [];
        foreach ($this->catalogs->entries($kind) as $entry) {
            $entries[$entry->id] = $entry;
        }
        $heldEntries = array_map(static fn (BookingAssignment $assignment): int => $assignment->entry, $held);
        $known = $this->knownPeople($given, $held);
        $rows = [];
        $problem = null;
        foreach ($given as $assignment) {
            $note = BookingRules::text($assignment->note ?? '', $limit);
            $entry = $entries[$assignment->entry] ?? null;
            $problem ??= match (true) {
                ! $entry instanceof CatalogEntry => BookingProblem::UnknownEntry,
                ! $entry->active && ! in_array($entry->id, $heldEntries, true) => BookingProblem::InactiveEntry,
                $assignment->person !== null && ! in_array($assignment->person, $known, true) => BookingProblem::UnknownPerson,
                $note === false => BookingProblem::TooLong,
                default => null,
            };
            $rows[] = [$assignment->entry, $assignment->person, is_string($note) ? $note : null];
        }

        return [$rows, $problem];
    }

    /**
     * The persons of the assignments that are in the directory or that the booking already held.
     *
     * @param  list<BookingAssignment>  $given
     * @param  list<BookingAssignment>  $held
     * @return list<int>
     */
    private function knownPeople(array $given, array $held): array
    {
        $person = static fn (BookingAssignment $assignment): ?int => $assignment->person;
        $persons = array_values(array_filter(array_map($person, $given), is_int(...)));

        return array_values(array_unique([...array_keys($this->people->names($persons)), ...array_filter(array_map($person, $held), is_int(...))]));
    }

    /**
     * @param  list<int>  $persons
     * @param  list<int>  $held
     * @return array<string, BookingProblem>
     */
    private function personProblems(array $persons, array $held): array
    {
        $new = array_values(array_diff($persons, $held));
        if (count($this->people->names($new)) !== count($new)) {
            return ['contributors' => BookingProblem::UnknownPerson];
        }

        return [];
    }

    /**
     * @param  list<int>  $parishes
     * @param  list<int>  $held
     * @return array<string, BookingProblem>
     */
    private function parishProblems(array $parishes, array $held, bool $required): array
    {
        if ($parishes === []) {
            return $required ? ['parishes' => BookingProblem::Required] : [];
        }
        $known = [];
        foreach ($this->parishes->all() as $parish) {
            $known[$parish->id] = $parish->active;
        }
        foreach ($parishes as $parish) {
            if (! isset($known[$parish])) {
                return ['parishes' => BookingProblem::UnknownParish];
            }
            if (! $known[$parish] && ! in_array($parish, $held, true)) {
                return ['parishes' => BookingProblem::InactiveParish];
            }
        }

        return [];
    }

    /**
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @return array<string, BookingProblem>
     */
    private function resourceProblems(array $rooms, array $equipment, ?Booking $current, bool $required): array
    {
        if ($rooms === [] && $equipment === []) {
            return $required ? ['rooms' => BookingProblem::ResourceRequired] : [];
        }
        $problems = [];
        $activeRooms = [];
        foreach ($this->resources->rooms() as $room) {
            $activeRooms[$room->id] = $room->active;
        }
        $activeEquipment = [];
        foreach ($this->resources->equipment() as $piece) {
            $activeEquipment[$piece->id] = $piece->active;
        }
        $held = ['rooms' => $current === null ? [] : $current->rooms, 'equipment' => $current === null ? [] : $current->equipment];
        foreach (['rooms' => [$rooms, $activeRooms], 'equipment' => [$equipment, $activeEquipment]] as $field => [$chosen, $active]) {
            foreach ($chosen as $id) {
                if (! isset($active[$id])) {
                    $problems[$field] = BookingProblem::UnknownResource;
                } elseif (! $active[$id] && ! in_array($id, $held[$field], true)) {
                    $problems[$field] ??= BookingProblem::InactiveResource;
                }
            }
        }

        return $problems;
    }

    /** @param list<int> $parishes */
    private function reaches(int $account, Permission $permission, array $parishes): bool
    {
        foreach ($parishes === [] ? [null] : $parishes as $parish) {
            if ($this->permissions->allows($account, $permission, $parish)) {
                return true;
            }
        }

        return false;
    }

    /** @param Links $links */
    private function link(int $id, array $links): void
    {
        foreach (self::IDS as [$key, $table, $column]) {
            if ($links[$key] !== []) {
                $this->db()->table($table)->insert(array_map(static fn (int $other): array => ['booking_id' => $id, $column => $other], $links[$key]));
            }
        }
        foreach (self::ASSIGNMENTS as [$key, $table, $column]) {
            if ($links[$key] !== []) {
                $this->db()->table($table)->insert(array_map(static fn (int $position, array $row): array => [
                    'booking_id' => $id,
                    'position' => $position,
                    $column => $row[0],
                    'person_id' => $row[1],
                    'note' => $row[2],
                ], array_keys($links[$key]), $links[$key]));
            }
        }
    }

    /** @return Links */
    private function linksOf(int $id): array
    {
        $links = $this->links([$id]);

        return [
            'parishes' => $links['parishes'][$id] ?? [],
            'rooms' => $links['rooms'][$id] ?? [],
            'equipment' => $links['equipment'][$id] ?? [],
            'contributors' => $links['contributors'][$id] ?? [],
            'roles' => $links['roles'][$id] ?? [],
            'services' => $links['services'][$id] ?? [],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array{parishes: array<int, list<int>>, rooms: array<int, list<int>>, equipment: array<int, list<int>>, contributors: array<int, list<int>>, roles: array<int, list<Assignment>>, services: array<int, list<Assignment>>}
     */
    private function links(array $ids): array
    {
        $links = ['parishes' => [], 'rooms' => [], 'equipment' => [], 'contributors' => [], 'roles' => [], 'services' => []];
        foreach (self::IDS as [$key, $table, $column]) {
            foreach ($this->db()->table($table)->whereIn('booking_id', $ids)->orderBy($column)->get(['booking_id', $column])->all() as $row) {
                $links[$key][self::int($row->booking_id ?? null)][] = self::int($row->{$column} ?? null);
            }
        }
        foreach (self::ASSIGNMENTS as [$key, $table, $column]) {
            foreach ($this->db()->table($table)->whereIn('booking_id', $ids)->orderBy('position')->get(['booking_id', $column, 'person_id', 'note'])->all() as $row) {
                $links[$key][self::int($row->booking_id ?? null)][] = [self::int($row->{$column} ?? null), self::optionalInt($row->person_id ?? null), self::optional($row->note ?? null)];
            }
        }

        return $links;
    }

    /**
     * @param  list<array<mixed>>  $rows
     * @return list<Booking>
     */
    private function hydrate(array $rows): array
    {
        $links = $this->links(array_map(static fn (array $row): int => self::int($row['id']), $rows));

        return array_map(static function (array $row) use ($links): Booking {
            $id = self::int($row['id']);

            return new Booking(
                $id,
                BookingKind::from(self::text($row['kind'])),
                self::text($row['title']),
                self::instant($row['starts_at']),
                self::instant($row['ends_at']),
                self::optional($row['short_title']),
                self::optional($row['topic']),
                self::optional($row['description']),
                self::optional($row['internal_remarks']),
                EventStatus::tryFrom(self::text($row['status'])),
                self::optionalInt($row['organizer_person_id']),
                (bool) $row['contact_internal_only'],
                RentalStatus::tryFrom(self::text($row['rental_status'])),
                self::optional($row['external_party_name']),
                self::optional($row['external_party_contact']),
                BlockReason::tryFrom(self::text($row['block_reason'])),
                self::optional($row['block_note']),
                $links['parishes'][$id] ?? [],
                $links['rooms'][$id] ?? [],
                $links['equipment'][$id] ?? [],
                self::int($row['created_by']),
                self::instant($row['created_at']),
                self::int($row['last_changed_by']),
                self::instant($row['last_changed_at']),
                self::optionalInt($row['deleted_by']),
                $row['deleted_at'] === null ? null : self::instant($row['deleted_at']),
                $links['contributors'][$id] ?? [],
                self::assigned($links['roles'][$id] ?? []),
                self::assigned($links['services'][$id] ?? []),
                (bool) $row['publish_website'],
                (bool) $row['publish_local_press'],
                (bool) $row['publish_notice_board'],
                ApprovalState::from(self::text($row['room_approval'])),
                ApprovalState::from(self::text($row['equipment_approval'])),
            );
        }, $rows);
    }

    /**
     * @param  list<Assignment>  $rows
     * @return list<BookingAssignment>
     */
    private static function assigned(array $rows): array
    {
        return array_map(static fn (array $row): BookingAssignment => new BookingAssignment(...$row), $rows);
    }

    private function existing(int $id): Booking
    {
        return $this->find($id) ?? throw new InvalidArgumentException("No booking {$id}.");
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        $unique = array_values(array_unique($ids));
        sort($unique);

        return $unique;
    }

    private static function differs(mixed $stored, mixed $value): bool
    {
        if (is_bool($value)) {
            return (bool) $stored !== $value;
        }
        if (is_int($value)) {
            return self::optionalInt($stored) !== $value;
        }

        return $stored !== $value;
    }

    private function now(): string
    {
        return $this->clock->now()->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    private function db(): ConnectionInterface
    {
        return $this->databases->connection();
    }

    private static function instant(mixed $value): DateTimeImmutable
    {
        $instant = DateTimeImmutable::createFromFormat(self::FORMAT, self::text($value), new DateTimeZone('UTC'));
        if ($instant === false) {
            throw new InvalidArgumentException('A stored time is not readable.');
        }

        return $instant;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function optionalInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function optional(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
