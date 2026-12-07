<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\ApprovalGroup;
use App\Modules\Scheduling\Contracts\ApprovalRecord;
use App\Modules\Scheduling\Contracts\Approvals;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingConflicts;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\ConflictRecord;
use App\Modules\Scheduling\Contracts\ConflictResolution;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Infrastructure\BookingSearchTable;
use App\Modules\Scheduling\Infrastructure\ConflictTrace;
use App\Modules\Scheduling\Infrastructure\DeliverBookingChange;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The trace of conflicts between saved bookings and what it reports (FR-BKG-034, FR-BKG-035, ADR-0069). */
#[CoversClass(ConflictTrace::class)]
#[CoversClass(BookingSearchTable::class)]
final class ConflictTraceTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private FrozenClock $clock;

    private Bookings $bookings;

    private BookingConflicts $conflicts;

    private ResourceCatalog $catalog;

    private int $martin;

    private int $anna;

    private int $building;

    private int $group;

    /** One buffer day before and after, needs approval, coupled with the foyer. */
    private int $saal;

    private int $foyer;

    /** No buffer, no coupling. */
    private int $keller;

    private int $beamer;

    private int $account;

    private int $approver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->bookings = $this->app->make(Bookings::class);
        $this->conflicts = $this->app->make(BookingConflicts::class);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $this->catalog = $this->app->make(ResourceCatalog::class);
        $building = $this->catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $this->catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        [$this->building, $this->group] = [$building, $group];
        $saal = $this->catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal', 1, 1, null, true));
        $foyer = $this->catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        $keller = $this->catalog->addRoom(new RoomDetails($building, $group, 'STM-KEL', 'Keller'));
        $beamer = $this->catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($keller);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->keller, $this->beamer] = [$saal, $foyer, $keller, $beamer];
        self::assertIsInt($this->catalog->couple($saal, $foyer, null));
        $permissions = $this->app->make(Permissions::class);
        $this->account = AccountFactory::new()->create()->id;
        $permissions->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings), new Grant(Permission::MaintainResources)]);
        $this->approver = AccountFactory::new()->create()->id;
        $permissions->replace($this->approver, [new Grant(Permission::ApproveRooms), new Grant(Permission::ApproveEquipment)]);
    }

    /** Moves the clock every service already holds forward to an instant. */
    private function at(string $instant): void
    {
        $this->clock->advance($this->clock->now()->diff(new DateTimeImmutable("{$instant} UTC")));
    }

    /** @param array<string, mixed> $changes */
    private function event(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Adventskonzert',
            'start' => '2026-12-20 17:00',
            'end' => '2026-12-20 19:00',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            ...$changes,
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function probe(array $changes = []): BookingDraft
    {
        return $this->event(['title' => 'Probe', 'start' => '2026-12-20 18:00', 'end' => '2026-12-20 20:00', 'status' => EventStatus::Planned, ...$changes]);
    }

    /** Saves a new booking and confirms the warnings it meets. */
    private function saved(BookingDraft $draft, ?int $account = null): int
    {
        $id = $this->bookings->create($draft, $account ?? $this->account);
        if ($id instanceof BookingProblems) {
            self::assertNotSame([], $id->warnings, 'The save is refused for another reason than a warning.');
            $id = $this->bookings->create(self::confirming($draft, $id), $account ?? $this->account);
        }
        self::assertIsInt($id);

        return $id;
    }

    /** Changes a booking and confirms the warnings the change meets. */
    private function changed(int $id, BookingDraft $draft, ?int $account = null): void
    {
        $problems = $this->bookings->update($id, $draft, $account ?? $this->account);
        if ($problems instanceof BookingProblems) {
            self::assertNotSame([], $problems->warnings, 'The save is refused for another reason than a warning.');
            $problems = $this->bookings->update($id, self::confirming($draft, $problems), $account ?? $this->account);
        }
        self::assertNull($problems);
    }

    private static function confirming(BookingDraft $draft, BookingProblems $problems): BookingDraft
    {
        return new BookingDraft(...[...get_object_vars($draft), 'confirmed' => array_map(static fn (Obstacle $warning): string => $warning->key(), $problems->warnings)]);
    }

    /**
     * The conflict events in the outbox, oldest first: booking, open records before and after.
     *
     * @return list<array{int, mixed, mixed}>
     */
    private static function reported(): array
    {
        $events = [];
        foreach (DB::table(OutboxTable::TABLE)->orderBy('id')->get()->all() as $row) {
            self::assertIsString($row->payload);
            $change = DeliverBookingChange::change((array) json_decode($row->payload, true, 16, JSON_THROW_ON_ERROR));
            if ($change->change->value === 'conflict') {
                self::assertSame(['conflicts'], array_keys($change->changes));
                $events[] = [$change->booking, ...$change->changes['conflicts']];
            }
        }

        return $events;
    }

    private function record(int $booking, int $index = 0): ConflictRecord
    {
        return $this->conflicts->of($booking)[$index] ?? self::fail('The booking has no such conflict record.');
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-034')]
    public function test_a_soft_conflict_is_recorded_once_for_both_bookings_and_reported_to_both(): void
    {
        $concert = $this->saved($this->event());
        self::assertSame([], $this->conflicts->of($concert));
        self::assertSame([], self::reported());

        $this->at('2026-12-07 10:00:00');
        $other = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($other, [new Grant(Permission::CreateBookings)]);
        $probe = $this->saved($this->probe(), $other);

        $records = $this->conflicts->of($probe);
        self::assertCount(1, $records);
        self::assertEquals($records, $this->conflicts->of($concert));
        $record = $records[0];
        self::assertSame([ObstacleType::Soft, ResourceKind::Room, $concert, $probe, $this->saal, $this->saal], [$record->type, $record->kind, $record->booking, $record->other, $record->resource, $record->otherResource]);
        $stored = [$this->bookings->find($concert), $this->bookings->find($probe)];
        self::assertEquals([$stored[1]?->startsAt, $stored[0]?->endsAt], [$record->from, $record->until], 'The span is the overlap of the two bookings.');
        self::assertEquals([new DateTimeImmutable('2026-12-07 10:00:00 UTC'), $other], [$record->detectedAt, $record->detectedBy]);
        self::assertSame([null, null, null, null], [$record->resolvedAt, $record->resolvedBy, $record->resolvedThrough, $record->resolution]);
        self::assertEquals([$record], $this->conflicts->records([$record->id, 999]));
        self::assertSame([], $this->conflicts->records([]));

        self::assertSame([[$concert, [], [$record->id]], [$probe, [], [$record->id]]], self::reported());
        self::assertSame(2, DB::table('bookings')->where('id', $concert)->value('revision'), 'The event of the other booking raises its revision.');

        $this->changed($probe, $this->probe(['title' => 'Hauptprobe']));
        self::assertEquals([$record], $this->conflicts->of($probe), 'A save that keeps the conflict keeps its record.');
        self::assertCount(2, self::reported());
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-034')]
    #[Requirement('FR-CAL-053')]
    public function test_a_changed_time_resolves_the_conflict_and_a_conflict_that_returns_is_a_new_record(): void
    {
        $concert = $this->saved($this->event());
        $probe = $this->saved($this->probe());
        $first = $this->record($probe)->id;

        $this->at('2026-12-08 11:00:00');
        $this->changed($probe, $this->probe(['start' => '2026-12-27 18:00', 'end' => '2026-12-27 20:00']));

        $resolved = $this->record($concert);
        self::assertSame($first, $resolved->id);
        self::assertEquals(
            [new DateTimeImmutable('2026-12-08 11:00:00 UTC'), $this->account, $probe, ConflictResolution::ChangedTime],
            [$resolved->resolvedAt, $resolved->resolvedBy, $resolved->resolvedThrough, $resolved->resolution],
        );
        self::assertNull(DB::table('booking_conflicts')->where('id', $first)->value('open_key'));
        self::assertSame([[$concert, [$first], []], [$probe, [$first], []]], array_slice(self::reported(), 2));

        $this->changed($concert, $this->event(['start' => '2026-12-27 17:00', 'end' => '2026-12-27 19:00']));

        $records = $this->conflicts->of($probe);
        self::assertCount(2, $records);
        self::assertSame([null, $first], [$records[0]->resolvedAt, $records[1]->id], 'The open record comes first.');
        // Only the open record is named for the bookings of a calendar day (FR-CAL-053).
        self::assertEquals([$records[0]], $this->conflicts->openOf([$concert, $probe]));
        self::assertEquals([$records[0]], $this->conflicts->openOf([$probe, 999]));
        self::assertSame([], $this->conflicts->openOf([999]));
        self::assertSame([], $this->conflicts->openOf([]));
        self::assertNotSame($first, $records[0]->id);
        self::assertSame([[$concert, [], [$records[0]->id]], [$probe, [], [$records[0]->id]]], array_slice(self::reported(), 4));
    }

    #[Requirement('FR-BKG-035')]
    public function test_a_changed_resource_a_cancellation_and_a_deletion_are_named_as_the_resolution(): void
    {
        $concert = $this->saved($this->event(['equipment' => [$this->beamer]]));

        $moved = $this->saved($this->probe(['equipment' => [$this->beamer]]));
        self::assertEqualsCanonicalizing([ResourceKind::Room, ResourceKind::Equipment], array_map(static fn (ConflictRecord $record): ResourceKind => $record->kind, $this->conflicts->of($moved)));
        $this->changed($moved, $this->probe(['rooms' => [$this->keller], 'equipment' => [$this->beamer]]));
        $byKind = [];
        foreach ($this->conflicts->of($moved) as $record) {
            $byKind[$record->kind->value] = $record->resolution;
        }
        self::assertSame(['equipment' => null, 'room' => ConflictResolution::ChangedResource], $byKind, 'The conflict on the equipment stays open.');
        $this->changed($moved, $this->probe(['rooms' => [$this->keller], 'equipment' => []]));
        self::assertSame([ConflictResolution::ChangedResource, ConflictResolution::ChangedResource], array_map(static fn (ConflictRecord $record): ?ConflictResolution => $record->resolution, $this->conflicts->of($moved)));

        $cancelled = $this->saved($this->probe(['title' => 'Stellprobe']));
        $this->changed($cancelled, $this->probe(['title' => 'Stellprobe', 'status' => EventStatus::Cancelled]));
        self::assertSame([ConflictResolution::Cancelled, $cancelled], [$this->record($cancelled)->resolution, $this->record($cancelled)->resolvedThrough]);

        $deleted = $this->saved($this->probe(['title' => 'Technikprobe']));
        $reports = count(self::reported());
        self::assertTrue($this->bookings->delete($deleted, $this->account));
        $record = $this->record($deleted);
        self::assertSame([ConflictResolution::Deleted, $deleted, $this->account], [$record->resolution, $record->resolvedThrough, $record->resolvedBy]);
        self::assertSame([[$concert, [$record->id], []]], array_slice(self::reported(), $reports), 'A deleted booking reports its deletion, the other booking the resolved conflict.');

        $open = $this->saved($this->probe(['title' => 'Generalprobe']));
        $this->changed($concert, $this->event(['equipment' => [$this->beamer], 'status' => EventStatus::Cancelled]));
        self::assertSame([ConflictResolution::Cancelled, $concert], [$this->record($open)->resolution, $this->record($open)->resolvedThrough], 'The change of the other booking resolves it.');
    }

    #[Requirement('FR-BKG-035')]
    public function test_a_removed_blocked_period_is_named_as_the_resolution(): void
    {
        $probe = $this->saved($this->probe(['rooms' => [$this->keller]]));
        $blocked = $this->saved(new BookingDraft(
            kind: BookingKind::BlockedPeriod,
            title: 'Renovation',
            start: '2026-12-20 08:00',
            end: '2026-12-21 08:00',
            rooms: [$this->keller],
            blockReason: $this->catalogId(BlockReason::Renovation),
        ));
        self::assertSame([ObstacleType::Soft, null], [$this->record($probe)->type, $this->record($probe)->resolution]);

        self::assertTrue($this->bookings->delete($blocked, $this->account));

        self::assertSame([ConflictResolution::RemovedBlockedPeriod, $blocked], [$this->record($probe)->resolution, $this->record($probe)->resolvedThrough]);
    }

    #[Requirement('FR-BKG-035')]
    public function test_a_tight_turnaround_covers_the_time_between_and_ends_with_the_buffer(): void
    {
        $concert = $this->saved($this->event());
        $next = $this->saved($this->event(['title' => 'Seniorennachmittag', 'start' => '2026-12-21 14:00', 'end' => '2026-12-21 16:00']));

        $record = $this->record($next);
        self::assertSame([ObstacleType::Tight, ResourceKind::Room, $this->saal, $this->saal], [$record->type, $record->kind, $record->resource, $record->otherResource]);
        self::assertEquals([$this->bookings->find($concert)?->endsAt, $this->bookings->find($next)?->startsAt], [$record->from, $record->until]);

        self::assertNull($this->catalog->changeRoom($this->saal, new RoomDetails($this->building, $this->group, 'STM-SAAL', 'Saal', 0, 0, null, true)));
        self::assertNull($this->record($next)->resolution, 'A changed buffer is noticed at the next save of one of the two bookings.');
        $this->changed($next, $this->event(['title' => 'Seniorentreff', 'start' => '2026-12-21 14:00', 'end' => '2026-12-21 16:00']));

        self::assertSame([ConflictResolution::Other, $next], [$this->record($next)->resolution, $this->record($next)->resolvedThrough]);
    }

    #[Requirement('FR-BKG-035')]
    public function test_a_conflict_through_a_coupling_names_the_room_of_each_booking(): void
    {
        $concert = $this->saved($this->event());
        $apero = $this->saved($this->probe(['title' => 'Apéro', 'rooms' => [$this->foyer]]));

        $record = $this->record($concert);
        self::assertSame([ObstacleType::Soft, $concert, $apero, $this->saal, $this->foyer], [$record->type, $record->booking, $record->other, $record->resource, $record->otherResource]);
        self::assertSame([$this->saal, $this->foyer], [$record->resourceOf($concert), $record->resourceOf($apero)]);

        $this->changed($concert, $this->event(['title' => 'Adventssingen']));
        self::assertCount(1, $this->conflicts->of($apero), 'Seen from the other booking it is the same record.');
        self::assertNull($this->record($apero)->resolution);
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-021')]
    public function test_a_granted_approval_refers_to_the_conflicts_resolved_before_it(): void
    {
        $approvals = $this->app->make(Approvals::class);
        $concert = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $probe = $this->saved($this->probe(['equipment' => [$this->beamer]]));
        $this->changed($probe, $this->probe(['start' => '2026-12-27 18:00', 'end' => '2026-12-27 20:00', 'equipment' => [$this->beamer]]));
        $resolved = array_map(static fn (ConflictRecord $record): int => $record->id, array_values(array_filter($this->conflicts->of($probe), static fn (ConflictRecord $record): bool => $record->kind === ResourceKind::Room)));
        self::assertCount(1, $resolved);

        self::assertNull($approvals->decide($probe, ApprovalGroup::Rooms, false, 'Noch offen', $this->approver));
        self::assertNull($approvals->decide($probe, ApprovalGroup::Rooms, true, null, $this->approver));
        self::assertNull($approvals->decide($probe, ApprovalGroup::Rooms, true, 'Bestätigt', $this->approver));
        self::assertNull($approvals->decide($concert, ApprovalGroup::Rooms, true, null, $this->approver));

        $referred = static fn (int $booking): array => array_map(static fn (ApprovalRecord $record): array => [$record->state, $record->conflicts], $approvals->history($booking));
        self::assertSame([
            [ApprovalState::NotApproved, []],
            [ApprovalState::Approved, $resolved],
            [ApprovalState::Approved, []],
        ], array_slice($referred($probe), -3), 'A refusal refers to nothing, the first approval to the resolution, a later one not again.');
        self::assertSame([ApprovalState::Approved, $resolved], array_slice($referred($concert), -1)[0], 'The approval of the other booking refers to it as well.');
        self::assertSame(3, DB::table('booking_approval_conflicts')->count() + 1, 'The conflict on the equipment belongs to the other group.');
    }

    #[Requirement('FR-BKG-035')]
    #[Requirement('FR-BKG-017')]
    public function test_the_search_separates_rooms_and_equipment_and_forgets_a_resolution_after_the_period(): void
    {
        $concert = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $probe = $this->saved($this->probe(['rooms' => [$this->keller], 'equipment' => [$this->beamer]]));
        $other = $this->saved($this->probe(['title' => 'Stellprobe']));
        $this->saved($this->event(['title' => 'Krippenspiel', 'start' => '2027-01-10 10:00', 'end' => '2027-01-10 11:00', 'rooms' => [$this->keller]]));
        $search = $this->app->make(BookingSearch::class);
        $found = static fn (BookingCondition $condition): array => $search->page(new BookingQuery(BookingKind::cases(), $condition), 0, 50);
        $open = static fn (BookingFact $fact): array => $found(BookingCondition::not(BookingCondition::test($fact, FactTest::IsEmpty)));

        self::assertSame([$concert, $other], $open(BookingFact::RoomConflicts));
        self::assertSame([$concert, $probe], $open(BookingFact::EquipmentConflicts));
        self::assertSame([], $open(BookingFact::RoomConflictsResolved));
        self::assertSame([], $open(BookingFact::EquipmentConflictsResolved));

        $this->at('2026-12-10 09:00:00');
        self::assertTrue($this->bookings->delete($other, $this->account));
        // The deleted booking is in no result; the concert keeps the trace of the resolution.
        self::assertSame([], $open(BookingFact::RoomConflicts));
        self::assertSame([$concert], $open(BookingFact::RoomConflictsResolved));
        self::assertSame([$concert], $found(BookingCondition::test(BookingFact::RoomConflictsResolved, FactTest::Is, ['soft'])));
        self::assertSame([], $open(BookingFact::EquipmentConflictsResolved));
        self::assertSame([$concert, $probe], $open(BookingFact::EquipmentConflicts));

        self::assertSame(365, $this->conflicts->period());
        self::assertFalse($this->conflicts->setPeriod(0));
        self::assertFalse($this->conflicts->setPeriod(3651));
        self::assertSame(365, $this->conflicts->period());
        self::assertTrue($this->conflicts->setPeriod(30));
        self::assertSame(30, $this->conflicts->period());

        $this->at('2027-01-09 09:00:00');
        self::assertSame([$concert], $open(BookingFact::RoomConflictsResolved), 'Thirty days after the resolution it still counts.');
        $this->at('2027-01-09 09:00:01');
        self::assertSame([], $open(BookingFact::RoomConflictsResolved));
        self::assertSame([$concert, $probe], $open(BookingFact::EquipmentConflicts));
        self::assertCount(1, $this->conflicts->of($other), 'The record itself is kept.');
    }
}
