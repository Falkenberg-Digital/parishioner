<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Availability;
use App\Modules\Scheduling\Contracts\AvailabilityQuery;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Domain\Conflicts;
use App\Modules\Scheduling\Infrastructure\AvailabilityTable;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Availability from the stored bookings and the confirmation of warnings (ADR-0055). */
#[CoversClass(AvailabilityTable::class)]
#[CoversClass(AvailabilityQuery::class)]
#[CoversClass(Obstacle::class)]
#[CoversClass(ObstacleType::class)]
#[CoversClass(BookingTable::class)]
#[UsesClass(Conflicts::class)]
final class AvailabilityTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private Availability $availability;

    private int $account;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $beamer;

    private int $coupling;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $this->availability = $this->app->make(Availability::class);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal', 1, 1));
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->beamer] = [$saal, $foyer, $beamer];
        $coupling = $catalog->couple($saal, $foyer, null);
        self::assertIsInt($coupling);
        $this->coupling = $coupling;
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings)]);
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

    private function saved(BookingDraft $draft): int
    {
        $id = $this->bookings->create($draft, $this->account);
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     * @return list<Obstacle>
     */
    private function ask(string $from, string $until, array $rooms, array $equipment = [], ?EventStatus $status = EventStatus::Confirmed, ?int $excluding = null): array
    {
        return $this->availability->obstacles(new AvailabilityQuery(new DateTimeImmutable($from), new DateTimeImmutable($until), $rooms, $equipment, BookingKind::Event, $status, $excluding));
    }

    #[Requirement('FR-BKG-012')]
    #[Requirement('FR-BKG-013')]
    #[Requirement('FR-BKG-008')]
    #[Requirement('FR-BKG-016')]
    #[Requirement('FR-BKG-011')]
    public function test_the_answer_names_every_obstacle_for_a_draft_without_writing_anything(): void
    {
        $concert = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $cancelled = $this->saved($this->event(['title' => 'Abgesagt', 'start' => '2026-12-21 17:00', 'end' => '2026-12-21 19:00', 'status' => EventStatus::Cancelled]));
        $deleted = $this->saved($this->event(['title' => 'Irrtum', 'start' => '2026-12-22 17:00', 'end' => '2026-12-22 19:00']));
        $this->bookings->delete($deleted, $this->account);
        $before = [DB::table('bookings')->count(), DB::table('booking_slots')->count(), DB::table('audit_records')->count()];

        self::assertEquals([
            new Obstacle(ObstacleType::Taken, ResourceKind::Room, $this->saal, $concert),
            new Obstacle(ObstacleType::Taken, ResourceKind::Equipment, $this->beamer, $concert),
        ], $this->ask('2026-12-20 17:00Z', '2026-12-20 19:00Z', [$this->saal], [$this->beamer]));
        self::assertEquals([new Obstacle(ObstacleType::Coupled, ResourceKind::Room, $this->foyer, $concert, $this->coupling)], $this->ask('2026-12-20 17:00Z', '2026-12-20 19:00Z', [$this->foyer]));
        self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $concert)], $this->ask('2026-12-20 17:00Z', '2026-12-20 19:00Z', [$this->saal], [], EventStatus::Planned));
        self::assertEquals([new Obstacle(ObstacleType::Tight, ResourceKind::Room, $this->saal, $concert)], $this->ask('2026-12-21 10:00Z', '2026-12-21 12:00Z', [$this->saal]), 'Within the day after.');
        self::assertSame([], $this->ask('2026-12-21 18:00Z', '2026-12-21 20:00Z', [$this->saal]), 'Cancelled and deleted bookings stand in no way.');
        self::assertSame([], $this->ask('2026-12-20 18:00Z', '2026-12-20 20:00Z', [$this->saal], [], EventStatus::Cancelled));
        self::assertSame([], $this->ask('2026-12-20 16:00Z', '2026-12-20 18:00Z', [$this->saal], [$this->beamer], EventStatus::Confirmed, $concert), 'The booking being edited is left out.');
        self::assertSame([], $this->ask('2026-12-20 18:00Z', '2026-12-20 20:00Z', []));
        self::assertSame($before, [DB::table('bookings')->count(), DB::table('booking_slots')->count(), DB::table('audit_records')->count()]);
        self::assertNotSame($cancelled, $concert);
    }

    #[Requirement('FR-BKG-033')]
    public function test_a_saved_booking_is_asked_as_it_stands_and_a_cancelled_rental_meets_nothing(): void
    {
        $rehearsal = $this->saved($this->event(['title' => 'Probe', 'status' => EventStatus::Planned]));
        $rental = fn (string $status, array $confirmed = []): BookingDraft => new BookingDraft(BookingKind::Rental, 'Geburtstag', '2026-12-20 16:00', '2026-12-20 18:00', rentalStatus: $this->catalogId($status), externalPartyName: 'Familie Huber', parishes: [$this->martin], rooms: [$this->saal], confirmed: $confirmed);
        $asked = $this->bookings->create($rental('requested'), $this->account);
        self::assertInstanceOf(BookingProblems::class, $asked);
        $id = $this->saved($rental('requested', array_map(static fn (Obstacle $warning): string => $warning->key(), $asked->warnings)));

        $booking = $this->bookings->find($id);
        self::assertNotNull($booking);
        self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $rehearsal)], $this->availability->of($booking), 'Itself is left out.');

        self::assertNull($this->bookings->update($id, $rental('cancelled'), $this->account));
        $cancelled = $this->bookings->find($id);
        self::assertNotNull($cancelled);
        self::assertSame([], $this->availability->of($cancelled));
    }

    #[Requirement('FR-EVT-031')]
    #[Requirement('FR-BKG-016')]
    #[Requirement('FR-BKG-011')]
    public function test_a_save_with_warnings_waits_for_their_confirmation_and_records_it(): void
    {
        $concert = $this->saved($this->event());
        $probe = $this->event(['title' => 'Probe', 'start' => '2026-12-20 18:00', 'end' => '2026-12-20 20:00', 'status' => EventStatus::Planned]);
        $count = DB::table('bookings')->count();

        $first = $this->bookings->create($probe, $this->account);
        self::assertInstanceOf(BookingProblems::class, $first);
        self::assertSame(['warnings' => BookingProblem::Unconfirmed], $first->fields);
        self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $concert)], $first->warnings);
        self::assertSame("soft:room:{$this->saal}:{$concert}", $first->warnings[0]->key());
        self::assertSame($count, DB::table('bookings')->count(), 'An unconfirmed save writes nothing.');

        $stale = $this->bookings->create(new BookingDraft(...[...get_object_vars($probe), 'confirmed' => ["tight:room:{$this->saal}:{$concert}"]]), $this->account);
        self::assertInstanceOf(BookingProblems::class, $stale, 'A confirmation of other warnings does not count.');

        $id = $this->bookings->create(new BookingDraft(...[...get_object_vars($probe), 'confirmed' => [$first->warnings[0]->key()]]), $this->account);
        self::assertIsInt($id);
        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'bookings.warnings-confirmed'), 1, 10)->records;
        self::assertCount(1, $records);
        self::assertSame([(string) $id, ['warnings' => "soft:room:{$this->saal}:{$concert}"]], [$records[0]->subjectId, $records[0]->after]);

        self::assertNull($this->bookings->update($id, new BookingDraft(...[...get_object_vars($probe), 'title' => 'Hauptprobe']), $this->account), 'An edit that keeps the time, status and resources asks nothing.');
        $moved = $this->bookings->update($id, new BookingDraft(...[...get_object_vars($probe), 'end' => '2026-12-20 21:00']), $this->account);
        self::assertInstanceOf(BookingProblems::class, $moved, 'A change of the time asks again.');
        self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $concert)], $moved->warnings);
    }

    #[Requirement('FR-BKG-016')]
    #[Requirement('FR-EVT-031')]
    public function test_confirming_a_planned_event_that_overlaps_is_refused_without_asking(): void
    {
        $concert = $this->saved($this->event());
        $probe = $this->event(['title' => 'Probe', 'start' => '2026-12-20 18:00', 'end' => '2026-12-20 20:00', 'status' => EventStatus::Planned, 'confirmed' => ["soft:room:{$this->saal}:{$concert}"]]);
        $id = $this->saved($probe);

        $result = $this->bookings->update($id, new BookingDraft(...[...get_object_vars($probe), 'status' => EventStatus::Confirmed]), $this->account);

        self::assertInstanceOf(BookingProblems::class, $result);
        self::assertSame(['rooms' => BookingProblem::Conflict], $result->fields, 'The soft conflict turns hard.');
        self::assertSame([], $result->warnings);
    }
}
