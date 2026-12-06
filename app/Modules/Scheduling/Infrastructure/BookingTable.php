<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAccess;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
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
 * The booking record of the current tenant (ADR-0050) with the rights of ADR-0051. A save checks
 * every field, then the account's right to the booking as it would be saved, and writes the row and
 * its links in one transaction.
 */
final readonly class BookingTable implements Bookings
{
    private const string FORMAT = 'Y-m-d H:i:s';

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

        return $this->db()->transaction(function () use ($row, $links, $account, $draft): int {
            $now = $this->now();
            $id = self::int($this->db()->table('bookings')->insertGetId($row + [
                'kind' => $draft->kind->value,
                'created_by' => $account,
                'created_at' => $now,
                'last_changed_by' => $account,
                'last_changed_at' => $now,
            ]));
            $this->link($id, $links);

            return $id;
        });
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

        $this->db()->transaction(function () use ($id, $row, $links, $account): void {
            $stored = get_object_vars($this->db()->table('bookings')->where('id', $id)->lockForUpdate()->first() ?? (object) []);
            $changed = array_filter($row, static fn (mixed $value, string $column): bool => self::differs($stored[$column] ?? null, $value), ARRAY_FILTER_USE_BOTH);
            $linksChanged = $this->linksOf($id) !== $links;
            if ($changed === [] && ! $linksChanged) {
                return;
            }
            $this->db()->table('bookings')->where('id', $id)->update($changed + [
                'last_changed_by' => $account,
                'last_changed_at' => $this->now(),
            ]);
            if ($linksChanged) {
                foreach (['booking_parishes', 'booking_rooms', 'booking_equipment'] as $table) {
                    $this->db()->table($table)->where('booking_id', $id)->delete();
                }
                $this->link($id, $links);
            }
        });

        return null;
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
     * ADR-0051 item 7).
     *
     * @return array{array<string, mixed>, array{parishes: list<int>, rooms: list<int>, equipment: list<int>}}|BookingProblems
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
        ];
        $problems += $this->parishProblems($links['parishes'], $current === null ? [] : $current->parishes, ! $blocked);
        $problems += $this->resourceProblems($links['rooms'], $links['equipment'], $current, $blocked);

        if ($problems === []) {
            return [$row, $links];
        }

        return new BookingProblems($problems);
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

    /** @param array{parishes: list<int>, rooms: list<int>, equipment: list<int>} $links */
    private function link(int $id, array $links): void
    {
        foreach ([['booking_parishes', 'parish_id', $links['parishes']], ['booking_rooms', 'room_id', $links['rooms']], ['booking_equipment', 'equipment_id', $links['equipment']]] as [$table, $column, $ids]) {
            if ($ids !== []) {
                $this->db()->table($table)->insert(array_map(static fn (int $other): array => ['booking_id' => $id, $column => $other], $ids));
            }
        }
    }

    /** @return array{parishes: list<int>, rooms: list<int>, equipment: list<int>} */
    private function linksOf(int $id): array
    {
        $links = $this->links([$id]);

        return ['parishes' => $links['parishes'][$id] ?? [], 'rooms' => $links['rooms'][$id] ?? [], 'equipment' => $links['equipment'][$id] ?? []];
    }

    /**
     * @param  list<int>  $ids
     * @return array{parishes: array<int, list<int>>, rooms: array<int, list<int>>, equipment: array<int, list<int>>}
     */
    private function links(array $ids): array
    {
        $links = ['parishes' => [], 'rooms' => [], 'equipment' => []];
        foreach (['parishes' => ['booking_parishes', 'parish_id'], 'rooms' => ['booking_rooms', 'room_id'], 'equipment' => ['booking_equipment', 'equipment_id']] as $key => [$table, $column]) {
            foreach ($this->db()->table($table)->whereIn('booking_id', $ids)->orderBy($column)->get(['booking_id', $column])->all() as $row) {
                $links[$key][self::int($row->booking_id ?? null)][] = self::int($row->{$column} ?? null);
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
            );
        }, $rows);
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
