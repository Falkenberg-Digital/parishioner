<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\Obstacle;
use App\Modules\Scheduling\Contracts\ObstacleType;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Modules\Scheduling\Infrastructure\SlotsTaken;
use App\Modules\Scheduling\Infrastructure\SlotTable;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The double-booking guard: what holds a room or piece of equipment, and what it refuses (ADR-0054). */
#[CoversClass(SlotTable::class)]
#[CoversClass(SlotsTaken::class)]
#[CoversClass(HardConflict::class)]
#[CoversClass(BookingTable::class)]
#[UsesClass(BookingRules::class)]
final class BookingGuardTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private ResourceCatalog $catalog;

    private int $account;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $kapelle;

    private int $beamer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $this->catalog = $this->app->make(ResourceCatalog::class);
        $building = $this->catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $this->catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $room = function (string $code, string $name) use ($building, $group): int {
            $id = $this->catalog->addRoom(new RoomDetails($building, $group, $code, $name));
            self::assertIsInt($id);

            return $id;
        };
        $this->saal = $room('STM-SAAL', 'Saal');
        $this->foyer = $room('STM-FOY', 'Foyer');
        $this->kapelle = $room('STM-KAP', 'Kapelle');
        $beamer = $this->catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($beamer);
        $this->beamer = $beamer;
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings), new Grant(Permission::MaintainResources), new Grant(Permission::ReleaseRentals)]);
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

    private function rental(RentalStatus|string $status, string $start = '2026-12-20 16:00', string $end = '2026-12-20 18:00'): BookingDraft
    {
        return new BookingDraft(BookingKind::Rental, 'Geburtstag', $start, $end, rentalStatus: $this->catalogId($status), externalPartyName: 'Familie Huber', parishes: [$this->martin], rooms: [$this->saal]);
    }

    private function blocked(string $start = '2026-12-20 16:00', string $end = '2026-12-20 18:00'): BookingDraft
    {
        return new BookingDraft(BookingKind::BlockedPeriod, 'Reinigung', $start, $end, blockReason: $this->catalogId(BlockReason::Cleaning), rooms: [$this->saal]);
    }

    private function saved(BookingDraft $draft): int
    {
        $id = $this->bookings->create($draft, $this->account);
        self::assertIsInt($id, 'The booking is saved.');

        return $id;
    }

    private function refused(int|BookingProblems|null $result): BookingProblems
    {
        self::assertInstanceOf(BookingProblems::class, $result, 'The save is refused.');

        return $result;
    }

    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-BKG-012')]
    public function test_an_overlap_of_two_confirmed_bookings_is_refused_naming_the_resource_and_the_booking(): void
    {
        $concert = $this->saved($this->event(['equipment' => [$this->beamer]]));
        $bookings = DB::table('bookings')->count();
        $slots = DB::table('booking_slots')->orderBy('resource_kind')->get(['resource_kind', 'resource_id', 'booking_id', 'starts_at', 'ends_at'])->map(static fn (object $row): array => (array) $row)->all();
        self::assertSame([
            ['resource_kind' => 'equipment', 'resource_id' => $this->beamer, 'booking_id' => $concert, 'starts_at' => '2026-12-20 16:00:00', 'ends_at' => '2026-12-20 18:00:00'],
            ['resource_kind' => 'room', 'resource_id' => $this->saal, 'booking_id' => $concert, 'starts_at' => '2026-12-20 16:00:00', 'ends_at' => '2026-12-20 18:00:00'],
        ], $slots, 'The whole span is held in UTC.');

        $problems = $this->refused($this->bookings->create($this->event(['title' => 'Probe', 'start' => '2026-12-20 18:59', 'end' => '2026-12-20 20:00', 'equipment' => [$this->beamer]]), $this->account));

        self::assertSame(['rooms' => BookingProblem::Conflict, 'equipment' => BookingProblem::Conflict], $problems->fields);
        self::assertEquals([new HardConflict(ResourceKind::Room, $this->saal, $concert), new HardConflict(ResourceKind::Equipment, $this->beamer, $concert)], $problems->conflicts);
        self::assertSame($bookings, DB::table('bookings')->count(), 'A refused save writes nothing.');
        self::assertSame(2, DB::table('booking_slots')->count());
        self::assertSame(0, DB::table('booking_rooms')->where('booking_id', '!=', $concert)->count());
    }

    #[Requirement('FR-BKG-037')]
    public function test_a_booking_of_another_parish_holds_the_room_and_keeps_its_own_parish(): void
    {
        $baden = $this->app->make(Parishes::class)->add('Baden', 'BAD');
        self::assertIsInt($baden);
        $guest = $this->saved($this->event(['title' => 'Firmung Baden', 'parishes' => [$baden], 'equipment' => [$this->beamer]]));

        $booking = $this->bookings->find($guest);
        self::assertSame([$baden], $booking?->parishes, 'The booking stays with its own parish.');
        self::assertSame([$this->saal], $booking->rooms, 'It occupies a room of St. Martin.');

        $problems = $this->refused($this->bookings->create($this->event(['title' => 'Probe']), $this->account));
        self::assertEquals([new HardConflict(ResourceKind::Room, $this->saal, $guest)], $problems->conflicts, 'The room\'s own parish meets the booking of the other.');
    }

    #[Requirement('FR-BKG-014')]
    public function test_back_to_back_spans_and_other_resources_do_not_conflict(): void
    {
        $this->saved($this->event());
        $this->saved($this->event(['title' => 'Vorher', 'start' => '2026-12-20 15:00', 'end' => '2026-12-20 17:00']));
        $this->saved($this->event(['title' => 'Nachher', 'start' => '2026-12-20 19:00', 'end' => '2026-12-20 21:00']));
        $this->saved($this->event(['title' => 'Daneben', 'rooms' => [$this->foyer]]));
        $this->saved($this->event(['title' => 'Nur Beamer', 'rooms' => [], 'equipment' => [$this->beamer]]));

        self::assertSame(5, DB::table('booking_slots')->count());
    }

    /** @return iterable<string, array{Closure(self): BookingDraft, bool, bool}> */
    public static function holders(): iterable
    {
        yield 'a confirmed event' => [static fn (self $test): BookingDraft => $test->event(['start' => '2026-12-20 16:00', 'end' => '2026-12-20 18:00']), true, false];
        yield 'a planned event' => [static fn (self $test): BookingDraft => $test->event(['start' => '2026-12-20 16:00', 'end' => '2026-12-20 18:00', 'status' => EventStatus::Planned]), false, true];
        yield 'a cancelled event' => [static fn (self $test): BookingDraft => $test->event(['start' => '2026-12-20 16:00', 'end' => '2026-12-20 18:00', 'status' => EventStatus::Cancelled]), false, false];
        yield 'a requested rental' => [static fn (self $test): BookingDraft => $test->rental(RentalStatus::Requested), true, false];
        yield 'a confirmed rental' => [static fn (self $test): BookingDraft => $test->rental(RentalStatus::Confirmed), true, false];
        yield 'a rental released for invoicing' => [static fn (self $test): BookingDraft => $test->rental(RentalStatus::ReleasedForInvoicing), true, false];
        yield 'a cancelled rental' => [static fn (self $test): BookingDraft => $test->rental(CatalogDefaults::CANCELLED), false, false];
        yield 'a blocked period' => [static fn (self $test): BookingDraft => $test->blocked(), true, false];
    }

    /**
     * The draft once more, confirming the warnings of a refusal (ADR-0055 item 5).
     */
    private function confirming(BookingDraft $draft, BookingProblems $problems): BookingDraft
    {
        return new BookingDraft(...[...get_object_vars($draft), 'confirmed' => array_map(static fn (Obstacle $warning): string => $warning->key(), $problems->warnings)]);
    }

    /** @param Closure(self): BookingDraft $holder */
    #[DataProvider('holders')]
    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-BKG-017')]
    #[Requirement('FR-EVT-025')]
    #[Requirement('FR-EVT-026')]
    #[Requirement('FR-EVT-027')]
    public function test_confirmed_events_rentals_and_blocked_periods_hold_their_resources(Closure $holder, bool $holds, bool $soft): void
    {
        $first = $this->saved($holder($this));

        $result = $this->bookings->create($this->event(), $this->account);

        if ($holds) {
            self::assertEquals([new HardConflict(ResourceKind::Room, $this->saal, $first)], $this->refused($result)->conflicts);
        } elseif ($soft) {
            self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $first)], $this->refused($result)->warnings);
            $this->saved($this->confirming($this->event(), $this->refused($result)));
        } else {
            self::assertIsInt($result);
        }
    }

    /** @param Closure(self): BookingDraft $holder */
    #[DataProvider('holders')]
    #[Requirement('FR-BKG-014')]
    #[Requirement('FR-EVT-025')]
    public function test_a_booking_that_holds_its_resources_cannot_be_saved_over_a_confirmed_one(Closure $holder, bool $holds, bool $soft): void
    {
        $concert = $this->saved($this->event());

        $result = $this->bookings->create($holder($this), $this->account);

        if ($holds) {
            self::assertEquals([new HardConflict(ResourceKind::Room, $this->saal, $concert)], $this->refused($result)->conflicts);
        } elseif ($soft) {
            self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $concert)], $this->refused($result)->warnings, 'A planned event is a soft conflict.');
            $this->saved($this->confirming($holder($this), $this->refused($result)));
        } else {
            self::assertIsInt($result, 'A cancelled event is no conflict at all.');
        }
    }

    #[Requirement('FR-BKG-038')]
    #[Requirement('FR-EVT-025')]
    public function test_cancelling_deleting_or_moving_a_booking_frees_its_time_at_once(): void
    {
        $concert = $this->saved($this->event());
        $draft = $this->event(['title' => 'Probe']);
        $this->refused($this->bookings->create($draft, $this->account));

        self::assertNull($this->bookings->update($concert, $this->event(['status' => EventStatus::Cancelled]), $this->account));
        $probe = $this->saved($draft);
        self::assertEquals([new HardConflict(ResourceKind::Room, $this->saal, $probe)], $this->refused($this->bookings->update($concert, $this->event(), $this->account))->conflicts, 'Confirming again needs the room free.');

        self::assertTrue($this->bookings->delete($probe, $this->account));
        self::assertNull($this->bookings->update($concert, $this->event(), $this->account));

        self::assertNull($this->bookings->update($concert, $this->event(['start' => '2026-12-21 17:00', 'end' => '2026-12-21 19:00']), $this->account));
        $this->saved($draft);
        self::assertNull($this->bookings->update($concert, $this->event(['start' => '2026-12-21 17:00', 'end' => '2026-12-21 19:00', 'rooms' => [$this->foyer]]), $this->account));
        $this->saved($this->event(['title' => 'Vesper', 'start' => '2026-12-21 17:00', 'end' => '2026-12-21 19:00']));
        self::assertSame(1, DB::table('booking_slots')->where('booking_id', $concert)->count());
    }

    #[Requirement('FR-BKG-014')]
    public function test_an_edit_that_conflicts_changes_nothing_and_an_edit_that_keeps_the_slots_saves(): void
    {
        $concert = $this->saved($this->event());
        $probe = $this->saved($this->event(['title' => 'Probe', 'start' => '2026-12-20 19:00', 'end' => '2026-12-20 21:00']));

        $this->refused($this->bookings->update($probe, $this->event(['title' => 'Längere Probe', 'start' => '2026-12-20 18:00', 'end' => '2026-12-20 21:00']), $this->account));

        $stored = $this->bookings->find($probe);
        self::assertSame(['Probe', '2026-12-20 18:00'], [$stored?->title, $stored?->startsAt->format('Y-m-d H:i')]);
        self::assertSame(['2026-12-20 18:00:00'], DB::table('booking_slots')->where('booking_id', $probe)->pluck('starts_at')->all());

        self::assertNull($this->bookings->update($concert, $this->event(['title' => 'Grosses Adventskonzert']), $this->account));
    }

    #[Requirement('FR-BKG-008')]
    #[Requirement('FR-BKG-007')]
    #[Requirement('FR-ADM-014')]
    public function test_a_coupling_blocks_the_coupled_room_in_both_directions_and_names_itself(): void
    {
        $coupling = $this->catalog->couple($this->saal, $this->foyer, 'Gemeinsamer Eingang');
        self::assertIsInt($coupling);
        $concert = $this->saved($this->event());

        $problems = $this->refused($this->bookings->create($this->event(['title' => 'Apéro', 'rooms' => [$this->foyer]]), $this->account));
        self::assertSame(['rooms' => BookingProblem::Conflict], $problems->fields);
        self::assertEquals([new HardConflict(ResourceKind::Room, $this->foyer, $concert, $coupling)], $problems->conflicts);

        $this->bookings->delete($concert, $this->account);
        $apero = $this->saved($this->event(['title' => 'Apéro', 'rooms' => [$this->foyer]]));
        self::assertEquals(
            [new HardConflict(ResourceKind::Room, $this->saal, $apero, $coupling)],
            $this->refused($this->bookings->create($this->event(), $this->account))->conflicts,
            'The blocking room is refused while the blocked room is occupied as well.',
        );
        $planned = $this->event(['status' => EventStatus::Planned]);
        $problems = $this->refused($this->bookings->create($planned, $this->account));
        self::assertEquals([new Obstacle(ObstacleType::Soft, ResourceKind::Room, $this->saal, $apero, $coupling)], $problems->warnings, 'A planned event is a soft conflict through a coupling as well.');
        $this->saved($this->confirming($planned, $problems));
    }

    #[Requirement('FR-BKG-008')]
    public function test_two_rooms_coupled_to_the_same_room_do_not_block_each_other(): void
    {
        self::assertIsInt($this->catalog->couple($this->saal, $this->foyer, null));
        self::assertIsInt($this->catalog->couple($this->kapelle, $this->foyer, null));

        $this->saved($this->event());
        $this->saved($this->event(['title' => 'Andacht', 'rooms' => [$this->kapelle]]));
        $this->saved($this->event(['title' => 'Beides', 'start' => '2026-12-22 17:00', 'end' => '2026-12-22 19:00', 'rooms' => [$this->saal, $this->foyer]]));

        self::assertSame(4, DB::table('booking_slots')->count());
    }

    #[Requirement('FR-BKG-008')]
    public function test_a_booking_on_both_coupled_rooms_reports_the_direct_conflict_once(): void
    {
        self::assertIsInt($this->catalog->couple($this->saal, $this->foyer, null));
        $apero = $this->saved($this->event(['title' => 'Apéro', 'rooms' => [$this->foyer]]));

        self::assertEquals(
            [new HardConflict(ResourceKind::Room, $this->foyer, $apero)],
            $this->refused($this->bookings->create($this->event(['rooms' => [$this->saal, $this->foyer]]), $this->account))->conflicts,
        );
    }

    #[Requirement('FR-BKG-008')]
    #[Requirement('FR-ADM-014')]
    public function test_a_coupling_counts_at_once_but_bookings_from_before_it_stay(): void
    {
        $concert = $this->saved($this->event());
        $apero = $this->saved($this->event(['title' => 'Apéro', 'rooms' => [$this->foyer]]));
        $coupling = $this->catalog->couple($this->saal, $this->foyer, null);
        self::assertIsInt($coupling);

        self::assertNull($this->bookings->update($concert, $this->event(['title' => 'Grosses Adventskonzert']), $this->account), 'An edit that keeps the slots saves.');
        self::assertEquals(
            [new HardConflict(ResourceKind::Room, $this->saal, $apero, $coupling)],
            $this->refused($this->bookings->update($concert, $this->event(['end' => '2026-12-20 19:30']), $this->account))->conflicts,
        );
    }
}
