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
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAccess;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Domain\BookingRights;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Domain\ChangeRules;
use App\Modules\Scheduling\Domain\Duplicates;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

/**
 * The booking record of the current tenant (ADR-0050) with the rights of ADR-0051 and the people,
 * tasks and flags of ADR-0052. A save checks every field, then the account's right to the booking as
 * it would be saved, and writes the row and its links in one transaction.
 *
 * @phpstan-type Assignment array{int, ?int, ?string}
 * @phpstan-type Links array{parishes: list<int>, rooms: list<int>, equipment: list<int>, contributors: list<int>, roles: list<Assignment>, services: list<Assignment>, publicationAreas: list<int>, printChannels: list<int>, advertisingChannels: list<int>}
 */
final readonly class BookingTable implements Bookings
{
    private const string FORMAT = 'Y-m-d H:i:s';

    /**
     * How often a save runs when the database ends it as the victim of a deadlock between parallel
     * saves, or of a lock it waited for too long. The work of a save is database statements only,
     * so it can run again (ADR-0054).
     */
    private const int ATTEMPTS = 8;

    /** The error numbers of a deadlock and of a lock wait that ran out. */
    private const array TRY_AGAIN = [1213, 1205];

    /** The link tables of plain identifiers: key, table, column. */
    private const array IDS = [
        ['parishes', 'booking_parishes', 'parish_id'],
        ['rooms', 'booking_rooms', 'room_id'],
        ['equipment', 'booking_equipment', 'equipment_id'],
        ['contributors', 'booking_contributors', 'person_id'],
        ['publicationAreas', 'booking_publication_areas', 'publication_area_id'],
        ['printChannels', 'booking_print_channels', 'print_channel_id'],
        ['advertisingChannels', 'booking_advertising_channels', 'advertising_channel_id'],
    ];

    /** The tables of role assignments and services: key, table, column of the catalog entry. */
    private const array ASSIGNMENTS = [
        ['roles', 'booking_roles', 'role_id'],
        ['services', 'booking_services', 'service_id'],
    ];

    /** Every link table, in the order they are cleared. */
    private const array LINKS = [['booking_parishes'], ['booking_rooms'], ['booking_equipment'], ['booking_contributors'], ['booking_roles'], ['booking_services'], ['booking_publication_areas'], ['booking_print_channels'], ['booking_advertising_channels']];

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
        private ChangeEvents $events,
        private SlotTable $slots,
        private Availability $availability,
        private ApprovalLedger $approvals,
        private ConflictTrace $trace,
        private OptionalModules $modules,
    ) {}

    public function all(): array
    {
        $rows = $this->db()->table('bookings')->whereNull('deleted_at')->orderBy('starts_at')->orderBy('id')->get()->all();

        return $this->hydrate(array_values(array_map(static fn (object $row): array => get_object_vars($row), $rows)));
    }

    public function some(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->db()->table('bookings')->whereIn('id', $ids)->whereNull('deleted_at')->get()->all();
        $found = [];
        foreach ($this->hydrate(array_values(array_map(static fn (object $row): array => get_object_vars($row), $rows))) as $booking) {
            $found[$booking->id] = $booking;
        }

        return array_values(array_filter(array_map(static fn (int $id): ?Booking => $found[$id] ?? null, array_values(array_unique($ids)))));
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
        $refusal = $this->mayCreateThis($draft->kind, $links['parishes'], $account) ? null : ($draft->kind === BookingKind::BlockedPeriod ? 'kind' : 'parishes');
        $refusal ??= $this->releaseRefused($row, null, $account) ? 'rental_status' : null;
        if ($refusal !== null) {
            return new BookingProblems([$refusal => BookingProblem::NotPermitted]);
        }

        $warnings = $this->confirmations($draft->kind, $row, $links, null, $draft->confirmed, true, true);
        if ($warnings instanceof BookingProblems) {
            return $warnings;
        }

        try {
            return $this->atomically(function () use ($row, $links, $account, $draft, $warnings): int {
                // An occurrence of a series names it from the start (ADR-0058 item 8); a save never changes it.
                $series = $draft->series === null || $draft->kind !== BookingKind::Event ? [] : ['series_id' => $draft->series, 'series_date' => $draft->seriesDate];
                $ids = array_map(fn (array $target): int => $this->insert($draft->kind, $row + $series, $target, $account), self::targets($draft->kind, $links));
                $this->confirmed($ids[0], $warnings);
                $this->released($ids, $row, null);

                return $ids[0];
            });
        } catch (SlotsTaken $taken) {
            return $taken->problems();
        }
    }

    /**
     * Runs the work of a save in a transaction. When the database ends it as the victim of a deadlock
     * between parallel saves, the save waits a moment, longer each time, and runs again; inside an
     * outer transaction it does not, because the database has ended that one too.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function atomically(Closure $work): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->db()->transaction($work);
            } catch (QueryException $exception) {
                if ($attempt >= self::ATTEMPTS || $this->db()->transactionLevel() > 0 || ! in_array($exception->errorInfo[1] ?? null, self::TRY_AGAIN, true)) {
                    throw $exception;
                }
                usleep(random_int(5_000, 20_000) * $attempt);
            }
        }
    }

    /**
     * Writes one new booking with its links, approvals and slots.
     *
     * @param  array<string, mixed>  $row
     * @param  Links  $links
     */
    private function insert(BookingKind $kind, array $row, array $links, int $account): int
    {
        if (BookingRules::occupies($kind->value, $this->holding($row))) {
            $this->slots->lock($links['rooms']);
        }
        $now = $this->now();
        $id = self::int($this->db()->table('bookings')->insertGetId($row + [
            'kind' => $kind->value,
            'created_by' => $account,
            'created_at' => $now,
            'last_changed_by' => $account,
            'last_changed_at' => $now,
        ]));
        $this->link($id, $links);
        $this->approvals->start($id, $kind, $links['rooms'], $links['equipment']);
        $this->guard($id, $kind, $row, $links);
        $this->events->record($id, BookingChangeKind::Created, [], $account);
        $this->trace->follow($this->existing($id), false, [], $account);

        return $id;
    }

    /**
     * The links of each booking a draft creates: a blocked period with several targets becomes one
     * blocked period per target (ADR-0057 item 2); anything else is one booking.
     *
     * @param  Links  $links
     * @return non-empty-list<Links>
     */
    private static function targets(BookingKind $kind, array $links): array
    {
        if ($kind !== BookingKind::BlockedPeriod || count($links['rooms']) + count($links['equipment']) < 2) {
            return [$links];
        }

        $each = [];
        foreach ($links['rooms'] as $room) {
            $each[] = ['rooms' => [$room], 'equipment' => []] + $links;
        }
        foreach ($links['equipment'] as $piece) {
            $each[] = ['rooms' => [], 'equipment' => [$piece]] + $links;
        }

        return $each === [] ? [$links] : $each;
    }

    /**
     * Whether the account may create a booking of the kind in these parishes: a blocked period needs
     * the maintenance of resources (ADR-0057 item 1), anything else the creation of bookings in every
     * parish (ADR-0051 item 1).
     *
     * @param  list<int>  $parishes
     */
    private function mayCreateThis(BookingKind $kind, array $parishes, int $account): bool
    {
        if ($kind === BookingKind::BlockedPeriod) {
            return $this->permissions->allows($account, Permission::MaintainResources);
        }
        foreach ($parishes === [] ? [null] : $parishes as $parish) {
            if (! $this->permissions->allows($account, Permission::CreateBookings, $parish)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a save sets a rental to released for invoicing, or takes it back, without the
     * permission to release rentals (ADR-0057 item 5).
     *
     * @param  array<string, mixed>  $row
     */
    private function releaseRefused(array $row, ?Booking $current, int $account): bool
    {
        $released = $this->releasedStatus();
        $now = self::optionalInt($row['rental_status_id'] ?? null) === $released;
        $before = $current !== null && $current->rentalStatus === $released;

        return $now !== $before && ! $this->permissions->allows($account, Permission::ReleaseRentals);
    }

    /**
     * Audits each rental the save released for invoicing (FR-BKG-031 criterion 2); keeping a
     * released rental released records nothing.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $row
     */
    private function released(array $ids, array $row, ?Booking $current): void
    {
        $released = $this->releasedStatus();
        if (self::optionalInt($row['rental_status_id'] ?? null) !== $released || $current?->rentalStatus === $released) {
            return;
        }
        foreach ($ids as $id) {
            $this->audit->record('bookings.rental-released', 'booking', $id, ['rental_status' => $current?->rentalStatus], ['rental_status' => $released]);
        }
    }

    /** The catalog entry of a shipped rental status. */
    private function rentalStatus(string $key): ?int
    {
        foreach ($this->catalogs->entries(CatalogKind::RentalStatus) as $entry) {
            if ($entry->key === $key) {
                return $entry->id;
            }
        }

        return null;
    }

    private function releasedStatus(): ?int
    {
        return $this->rentalStatus(CatalogDefaults::RELEASED);
    }

    /**
     * The status a row holds its resources by: an event's status, `cancelled` for a cancelled
     * rental (ADR-0057 item 4), otherwise none.
     *
     * @param  array<string, mixed>  $row
     */
    private function holding(array $row): ?string
    {
        $rental = self::optionalInt($row['rental_status_id'] ?? null);
        if ($rental !== null && $rental === $this->rentalStatus(CatalogDefaults::CANCELLED)) {
            return EventStatus::Cancelled->value;
        }

        return self::optional($row['status'] ?? null);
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

        if ($current->kind === BookingKind::BlockedPeriod && count($links['rooms']) + count($links['equipment']) > 1) {
            return new BookingProblems(['rooms' => BookingProblem::OneTarget]);
        }
        if ($this->releaseRefused($row, $current, $account)) {
            return new BookingProblems(['rental_status' => BookingProblem::NotPermitted]);
        }

        $moved = $this->stamp($row) !== [$current->startsAt->format(self::FORMAT), $current->endsAt->format(self::FORMAT), $this->holding(['status' => $current->status?->value, 'rental_status_id' => $current->rentalStatus])]
            || $current->rooms !== $links['rooms'] || $current->equipment !== $links['equipment'];
        // The comparison for duplicates runs again only when what it compares changed (ADR-0065 item 2).
        $renamed = Duplicates::title(self::text($row['title'] ?? null)) !== Duplicates::title($current->title)
            || self::text($row['starts_at'] ?? null) !== $current->startsAt->format(self::FORMAT)
            || $current->parishes !== $links['parishes'];
        $warnings = $this->confirmations($current->kind, $row, $links, $current->id, $draft->confirmed, $moved, $renamed);
        if ($warnings instanceof BookingProblems) {
            return $warnings;
        }

        try {
            $this->atomically(function () use ($current, $row, $links, $account, $warnings): void {
                $this->save($current, $row, $links, $account);
                $this->confirmed($current->id, $warnings);
                $this->released([$current->id], $row, $current);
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
        if (BookingRules::occupies($current->kind->value, $this->holding($row))) {
            $this->slots->lock($links['rooms']);
        }
        /** @var array<string, mixed> $stored */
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
        $moved = array_intersect_key($changed, ['starts_at' => true, 'ends_at' => true, 'status' => true, 'rental_status_id' => true]) !== [];
        if ($moved || $storedLinks['rooms'] !== $links['rooms'] || $storedLinks['equipment'] !== $links['equipment']) {
            $this->guard($id, $current->kind, $row, $links);
        }
        $approvals = $this->approvals->states($id);
        $touched = array_keys(array_filter([
            'start' => array_key_exists('starts_at', $changed),
            'end' => array_key_exists('ends_at', $changed),
            'rooms' => $storedLinks['rooms'] !== $links['rooms'],
            'equipment' => $storedLinks['equipment'] !== $links['equipment'],
        ]));
        $this->approvals->follow($id, $current->kind, $links['rooms'], $links['equipment'], $touched, $account);
        $cancelled = $this->holding($row) === EventStatus::Cancelled->value && $this->holding($stored) !== EventStatus::Cancelled->value;
        $this->events->record(
            $id,
            $cancelled ? BookingChangeKind::Cancelled : BookingChangeKind::Changed,
            ChangeRules::changes($stored, $changed, $storedLinks, $links) + ChangeRules::approvals(self::states($approvals), self::states($this->approvals->states($id))),
            $account,
        );
        $this->trace->follow($this->existing($id), $cancelled, $touched, $account);
    }

    /**
     * What a save must confirm before it is written (ADR-0055 item 5, ADR-0065 item 3): the confirmed
     * warnings when nothing is left to confirm, otherwise the refusal that lists the unconfirmed
     * warnings and the unconfirmed resembling bookings together.
     *
     * @param  array<string, mixed>  $row
     * @param  Links  $links
     * @param  list<string>  $confirmed
     * @return list<Obstacle>|BookingProblems
     */
    private function confirmations(BookingKind $kind, array $row, array $links, ?int $excluding, array $confirmed, bool $moved, bool $renamed): array|BookingProblems
    {
        $warnings = $moved ? $this->warnings($kind, $row, $links, $excluding, $confirmed) : [];
        $duplicates = $renamed ? Duplicates::unconfirmed($this->resembling($kind, $row, $links, $excluding), $confirmed) : [];
        if (! $warnings instanceof BookingProblems && $duplicates === []) {
            return $warnings;
        }
        $fields = $warnings instanceof BookingProblems ? $warnings->fields : [];
        if ($duplicates !== []) {
            $fields['duplicates'] = BookingProblem::Resembles;
        }

        return new BookingProblems($fields, [], $warnings instanceof BookingProblems ? $warnings->warnings : [], $duplicates);
    }

    /**
     * The events and rentals that resemble the row about to be saved: same start, same title, a
     * parish in common, not deleted and not cancelled (ADR-0065 item 1).
     *
     * @param  array<string, mixed>  $row
     * @param  Links  $links
     * @return list<int>
     */
    private function resembling(BookingKind $kind, array $row, array $links, ?int $excluding): array
    {
        if ($links['parishes'] === [] || ! Duplicates::compared($kind->value, $this->holding($row))) {
            return [];
        }
        $rows = $this->db()->table('bookings')
            ->whereNull('deleted_at')
            ->where('starts_at', self::text($row['starts_at'] ?? null))
            ->whereIn('kind', [BookingKind::Event->value, BookingKind::Rental->value])
            ->when($excluding !== null, static fn (Builder $query): Builder => $query->where('id', '!=', $excluding))
            ->orderBy('id')
            ->get(['id', 'kind', 'title', 'status', 'rental_status_id'])
            ->all();
        $candidates = [];
        foreach ($rows as $other) {
            $other = ['id' => $other->id ?? null, 'kind' => $other->kind ?? null, 'title' => $other->title ?? null, 'status' => $other->status ?? null, 'rental_status_id' => $other->rental_status_id ?? null];
            if (Duplicates::compared(self::text($other['kind']), $this->holding($other))) {
                $id = self::int($other['id'] ?? null);
                $parishes = $this->db()->table('booking_parishes')->where('booking_id', $id)->pluck('parish_id')->all();
                $candidates[] = ['id' => $id, 'title' => self::text($other['title'] ?? null), 'parishes' => array_values(array_map(self::int(...), $parishes))];
            }
        }

        return Duplicates::resembling(self::text($row['title'] ?? null), $links['parishes'], $candidates);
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
            EventStatus::tryFrom($this->holding($row) ?? ''),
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
     * The start, end and the status a row holds its resources by.
     *
     * @param  array<string, mixed>  $row
     * @return array{string, string, ?string}
     */
    private function stamp(array $row): array
    {
        return [self::text($row['starts_at'] ?? null), self::text($row['ends_at'] ?? null), $this->holding($row)];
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
            BookingRules::occupies($kind->value, $this->holding($row)),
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
                $this->events->record($booking->id, BookingChangeKind::Deleted, [], $account);
                $this->trace->follow($this->existing($booking->id), false, [], $account);
            }

            return true;
        });
    }

    public function access(Booking $booking, int $account): BookingAccess
    {
        if ($booking->kind === BookingKind::BlockedPeriod) {
            // Blocked periods belong to the maintenance of resources (ADR-0057 item 1).
            $maintain = $booking->deletedAt === null && $this->permissions->allows($account, Permission::MaintainResources);

            return new BookingAccess($maintain, $maintain, $maintain || $this->permissions->allows($account, Permission::AdministerTenant), $maintain ? null : Permission::MaintainResources);
        }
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
        return $this->creatableKinds($account) !== [];
    }

    public function creatableKinds(int $account): array
    {
        $bookings = $this->permissions->allows($account, Permission::CreateBookings);
        foreach ($this->parishes->all() as $parish) {
            $bookings = $bookings || ($parish->active && $this->permissions->allows($account, Permission::CreateBookings, $parish->id));
        }

        return array_values(array_filter(
            BookingKind::cases(),
            fn (BookingKind $kind): bool => $kind === BookingKind::BlockedPeriod ? $this->permissions->allows($account, Permission::MaintainResources) : $bookings,
        ));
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
            'rental_status_id' => $rental ? $draft->rentalStatus : null,
            'renter_person_id' => $rental ? $draft->renter : null,
            'external_party_name' => $rental ? $text('external_party_name', BookingRules::line($draft->externalPartyName, BookingRules::PARTY_NAME_LENGTH), false) : null,
            'external_party_contact' => $rental ? $text('external_party_contact', BookingRules::text($draft->externalPartyContact, BookingRules::PARTY_CONTACT_LENGTH), false) : null,
            'block_reason_id' => $blocked ? $draft->blockReason : null,
            'block_note' => $blocked ? $text('block_note', BookingRules::text($draft->blockNote, BookingRules::BLOCK_NOTE_LENGTH), false) : null,
            'publish_website' => ! $blocked && $draft->publishWebsite,
            'publish_local_press' => ! $blocked && $draft->publishLocalPress,
            'publish_notice_board' => ! $blocked && $draft->publishNoticeBoard,
        ];
        $problems += $this->registration($draft, $event, $current, $row);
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
        if ($rental) {
            $problems += array_filter([
                'rental_status' => $this->entryProblem(CatalogKind::RentalStatus, $draft->rentalStatus, $current?->rentalStatus),
                'renter' => $this->renterProblem($draft, $row, $current),
            ]);
        }
        if ($blocked) {
            $problems += array_filter(['block_reason' => $this->entryProblem(CatalogKind::BlockReason, $draft->blockReason, $current?->blockReason)]);
        }
        $links = [
            'parishes' => self::ids($draft->parishes),
            'rooms' => self::ids($draft->rooms),
            'equipment' => self::ids($draft->equipment),
            'contributors' => $event ? self::ids($draft->contributors) : [],
            'roles' => [],
            'services' => [],
            'publicationAreas' => $blocked ? [] : self::ids($draft->publicationAreas),
            'printChannels' => $blocked ? [] : self::ids($draft->printChannels),
            'advertisingChannels' => $blocked ? [] : self::ids($draft->advertisingChannels),
        ];
        $problems += $this->listedProblems(CatalogKind::PublicationArea, 'publication_areas', $links['publicationAreas'], $current === null ? [] : $current->publicationAreas);
        $problems += $this->listedProblems(CatalogKind::PrintChannel, 'print_channels', $links['printChannels'], $current === null ? [] : $current->printChannels);
        $problems += $this->listedProblems(CatalogKind::AdvertisingChannel, 'advertising_channels', $links['advertisingChannels'], $current === null ? [] : $current->advertisingChannels);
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
     * The registration deadline and contact of an event (ADR-0104 item 2): taken from the draft while
     * the registration module is on, kept as stored while it is off, and empty for other kinds.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, BookingProblem>
     */
    private function registration(BookingDraft $draft, bool $event, ?Booking $current, array &$row): array
    {
        if (! $event) {
            $row['registration_deadline_at'] = null;
            $row['registration_person_id'] = null;

            return [];
        }
        if (! $this->modules->isEnabled(OptionalModules::REGISTRATION)) {
            $row['registration_deadline_at'] = $current?->registrationDeadline?->format(self::FORMAT);
            $row['registration_person_id'] = $current?->registrationPerson;

            return [];
        }
        $deadline = BookingRules::deadline($draft->registrationDeadline, $this->regional->current()->timeZone);
        $row['registration_deadline_at'] = $deadline instanceof DateTimeImmutable ? $deadline->format(self::FORMAT) : null;
        $row['registration_person_id'] = $draft->registrationPerson;
        $person = $draft->registrationPerson;

        return array_filter([
            'registration_deadline' => $deadline === false ? BookingProblem::InvalidTime : null,
            'registration_person' => $person !== null && $person !== $current?->registrationPerson && $this->people->displayName($person) === null ? BookingProblem::UnknownPerson : null,
        ]);
    }

    /**
     * A new assignment needs an active publication area, print channel or advertising channel; one the
     * booking carries stays (ADR-0063 item 5, ADR-0098 item 3).
     *
     * @param  list<int>  $chosen
     * @param  list<int>  $held
     * @return array<string, BookingProblem>
     */
    private function listedProblems(CatalogKind $kind, string $field, array $chosen, array $held): array
    {
        if ($chosen === []) {
            return [];
        }
        $known = [];
        foreach ($this->catalogs->entries($kind) as $entry) {
            $known[$entry->id] = $entry->active;
        }
        foreach ($chosen as $entry) {
            if (! isset($known[$entry])) {
                return [$field => BookingProblem::UnknownEntry];
            }
            if (! $known[$entry] && ! in_array($entry, $held, true)) {
                return [$field => BookingProblem::InactiveEntry];
            }
        }

        return [];
    }

    /**
     * The problem of a rental status or block reason: none given, not in the catalog, or deactivated
     * and not held by the booking (ADR-0057 items 3 and 4).
     */
    private function entryProblem(CatalogKind $kind, ?int $chosen, ?int $held): ?BookingProblem
    {
        if ($chosen === null) {
            return BookingProblem::Required;
        }
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->id === $chosen) {
                return $entry->active || $chosen === $held ? null : BookingProblem::InactiveEntry;
            }
        }

        return BookingProblem::UnknownEntry;
    }

    /**
     * The problem of a rental's renter: a person of the directory or an external party name is
     * required (ADR-0057 item 6).
     *
     * @param  array<string, mixed>  $row
     */
    private function renterProblem(BookingDraft $draft, array $row, ?Booking $current): ?BookingProblem
    {
        if ($draft->renter === null) {
            return ($row['external_party_name'] ?? null) === null ? BookingProblem::Required : null;
        }

        return $draft->renter !== $current?->renter && $this->people->displayName($draft->renter) === null ? BookingProblem::UnknownPerson : null;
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
            'publicationAreas' => $links['publicationAreas'][$id] ?? [],
            'printChannels' => $links['printChannels'][$id] ?? [],
            'advertisingChannels' => $links['advertisingChannels'][$id] ?? [],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array{parishes: array<int, list<int>>, rooms: array<int, list<int>>, equipment: array<int, list<int>>, contributors: array<int, list<int>>, roles: array<int, list<Assignment>>, services: array<int, list<Assignment>>, publicationAreas: array<int, list<int>>, printChannels: array<int, list<int>>, advertisingChannels: array<int, list<int>>}
     */
    private function links(array $ids): array
    {
        $links = ['parishes' => [], 'rooms' => [], 'equipment' => [], 'contributors' => [], 'roles' => [], 'services' => [], 'publicationAreas' => [], 'printChannels' => [], 'advertisingChannels' => []];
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
                self::optionalInt($row['rental_status_id']),
                self::optional($row['external_party_name']),
                self::optional($row['external_party_contact']),
                self::optionalInt($row['block_reason_id']),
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
                self::optionalInt($row['renter_person_id']),
                self::optionalInt($row['series_id'] ?? null),
                self::optional($row['series_date'] ?? null),
                $links['publicationAreas'][$id] ?? [],
                $links['printChannels'][$id] ?? [],
                $links['advertisingChannels'][$id] ?? [],
                ($row['registration_deadline_at'] ?? null) === null ? null : self::instant($row['registration_deadline_at']),
                self::optionalInt($row['registration_person_id'] ?? null),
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

    /**
     * @param  array{rooms: ApprovalState, equipment: ApprovalState}  $states
     * @return array{rooms: string, equipment: string}
     */
    private static function states(array $states): array
    {
        return ['rooms' => $states['rooms']->value, 'equipment' => $states['equipment']->value];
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
