<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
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
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Domain\BookingRights;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The booking record of a tenant (FR-EVT-001 to FR-EVT-033, ADR-0050, ADR-0051). */
#[CoversClass(BookingTable::class)]
#[CoversClass(Booking::class)]
#[CoversClass(BookingDraft::class)]
#[CoversClass(BookingProblems::class)]
#[CoversClass(BookingAccess::class)]
#[UsesClass(BookingRules::class)]
#[UsesClass(BookingRights::class)]
final class BookingTableTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private FrozenClock $clock;

    private int $martin;

    private int $baden;

    private int $anna;

    private int $saal;

    private int $beamer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->bookings = $this->app->make(Bookings::class);
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        $this->martin = $martin;
        $this->baden = $baden;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($beamer);
        $this->saal = $saal;
        $this->beamer = $beamer;
    }

    /** @param list<Grant> $grants */
    private function account(array $grants, ?int $person = null): int
    {
        $attributes = $person === null ? [] : ['person_id' => $person];
        $account = AccountFactory::new()->create($attributes);
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account->id;
    }

    private function creator(): int
    {
        return $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
    }

    /** @param array<string, mixed> $changes */
    private function event(array $changes = []): BookingDraft
    {
        $values = [
            'kind' => BookingKind::Event,
            'title' => 'Adventskonzert',
            'start' => '2026-12-20 17:00',
            'end' => '2026-12-20T19:30',
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            ...$changes,
        ];

        return new BookingDraft(...$values);
    }

    private function created(BookingDraft $draft, ?int $account = null): Booking
    {
        $id = $this->bookings->create($draft, $account ?? $this->creator());
        self::assertIsInt($id);

        return $this->bookings->find($id) ?? self::fail('Not stored.');
    }

    /** @return array<string, BookingProblem> */
    private function problems(int|BookingProblems|null $result): array
    {
        self::assertInstanceOf(BookingProblems::class, $result);

        return $result->fields;
    }

    #[Requirement('FR-EVT-001')]
    #[Requirement('FR-EVT-003')]
    #[Requirement('FR-LST-044')]
    public function test_some_bookings_are_read_at_once_in_the_order_asked_for_without_the_deleted_ones(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings)]);
        $first = $this->bookings->create($this->event(['title' => 'Erste', 'rooms' => []]), $account);
        $second = $this->bookings->create($this->event(['title' => 'Zweite', 'start' => '2026-12-21 17:00', 'end' => '2026-12-21 18:00']), $account);
        $third = $this->bookings->create($this->event(['title' => 'Dritte', 'rooms' => []]), $account);
        self::assertIsInt($first);
        self::assertIsInt($second);
        self::assertIsInt($third);
        self::assertTrue($this->bookings->delete($third, $account));

        $some = $this->bookings->some([$second, $third, 999_999, $first, $second]);

        self::assertSame([$second, $first], array_map(static fn ($booking): int => $booking->id, $some));
        self::assertSame('Zweite', $some[0]->title);
        self::assertSame([$this->saal], $some[0]->rooms);
        self::assertSame([], $this->bookings->some([]));
    }

    #[Requirement('FR-EVT-004')]
    #[Requirement('FR-EVT-006')]
    #[Requirement('FR-EVT-008')]
    #[Requirement('FR-EVT-013')]
    #[Requirement('FR-EVT-018')]
    #[Requirement('FR-EVT-019')]
    #[Requirement('FR-EVT-024')]
    #[Requirement('FR-EVT-005')]
    public function test_an_event_is_stored_with_utc_times_its_links_and_who_created_it(): void
    {
        $account = $this->creator();
        $booking = $this->created($this->event([
            'shortTitle' => ' Konzert ',
            'topic' => 'Musik',
            'description' => "Mit Chor.\r\nEintritt frei. ",
            'internalRemarks' => 'Schlüssel beim Sakristan',
            'contactInternalOnly' => true,
            'parishes' => [$this->baden, $this->martin, $this->martin],
            'equipment' => [$this->beamer],
        ]), $account);

        self::assertSame(BookingKind::Event, $booking->kind);
        self::assertSame('Adventskonzert', $booking->title);
        self::assertSame('Konzert', $booking->shortTitle);
        self::assertSame('Musik', $booking->topic);
        self::assertSame("Mit Chor.\nEintritt frei.", $booking->description);
        self::assertSame('Schlüssel beim Sakristan', $booking->internalRemarks);
        self::assertSame('2026-12-20 16:00', $booking->startsAt->format('Y-m-d H:i'), 'Zurich is one hour ahead of UTC in winter.');
        self::assertSame('2026-12-20 18:30', $booking->endsAt->format('Y-m-d H:i'));
        self::assertSame(EventStatus::Confirmed, $booking->status, 'An event is confirmed unless chosen otherwise.');
        self::assertSame($this->anna, $booking->organizer);
        self::assertTrue($booking->contactInternalOnly);
        self::assertSame([$this->martin, $this->baden], $booking->parishes);
        self::assertSame([$this->saal], $booking->rooms);
        self::assertSame([$this->beamer], $booking->equipment);
        self::assertNull($booking->rentalStatus);
        self::assertNull($booking->blockReason);
        self::assertSame([$account, '2026-12-06 09:00', $account, '2026-12-06 09:00'], [$booking->createdBy, $booking->createdAt->format('Y-m-d H:i'), $booking->lastChangedBy, $booking->lastChangedAt->format('Y-m-d H:i')]);
        self::assertNull($booking->deletedAt);
        self::assertSame([$booking->id], array_map(static fn (Booking $b): int => $b->id, $this->bookings->all()));
    }

    #[Requirement('FR-EVT-006')]
    #[Requirement('NFR-I18N-008')]
    public function test_wall_times_on_the_days_the_clocks_change_are_read_in_the_tenants_zone(): void
    {
        $spring = $this->created($this->event(['start' => '2027-03-28 02:30', 'end' => '2027-03-28 04:00']));
        $autumn = $this->created($this->event(['start' => '2027-10-31 02:30', 'end' => '2027-10-31 03:30']));

        self::assertSame('2027-03-28 01:30', $spring->startsAt->format('Y-m-d H:i'), 'A wall time in the gap moves forward.');
        self::assertSame('2027-03-28 02:00', $spring->endsAt->format('Y-m-d H:i'));
        self::assertSame('2027-10-31 00:30', $autumn->startsAt->format('Y-m-d H:i'), 'A repeated wall time is the earlier instant.');
        self::assertSame('2027-10-31 02:30', $autumn->endsAt->format('Y-m-d H:i'));
    }

    #[Requirement('FR-EVT-006')]
    #[Requirement('FR-EVT-007')]
    public function test_a_duration_may_stand_in_for_the_end_and_must_agree_with_it(): void
    {
        $booking = $this->created($this->event(['end' => null, 'durationMinutes' => 90]));
        self::assertSame('2026-12-20 17:30', $booking->endsAt->format('Y-m-d H:i'));

        self::assertSame(['duration' => BookingProblem::DurationMismatch], $this->problems($this->bookings->create($this->event(['durationMinutes' => 60]), $this->creator())));
        self::assertIsInt($this->bookings->create($this->event(['title' => 'Probe', 'durationMinutes' => 150, 'rooms' => []]), $this->creator()), 'A duration that agrees with the end is accepted.');
    }

    #[Requirement('FR-EVT-028')]
    #[Requirement('FR-EVT-029')]
    #[Requirement('FR-EVT-004')]
    #[Requirement('FR-EVT-006')]
    #[Requirement('FR-EVT-013')]
    #[Requirement('FR-EVT-018')]
    #[Requirement('FR-EVT-005')]
    public function test_every_refused_field_of_a_save_is_reported_together_and_nothing_is_written(): void
    {
        $problems = $this->problems($this->bookings->create(new BookingDraft(
            BookingKind::Event,
            '   ',
            '',
            durationMinutes: 0,
            shortTitle: str_repeat('a', 61),
            topic: str_repeat('a', 101),
            description: str_repeat('a', 20001),
            internalRemarks: str_repeat('a', 5001),
        ), $this->creator()));

        self::assertSame([
            'title' => BookingProblem::Required,
            'short_title' => BookingProblem::TooLong,
            'topic' => BookingProblem::TooLong,
            'description' => BookingProblem::TooLong,
            'internal_remarks' => BookingProblem::TooLong,
            'start' => BookingProblem::Required,
            'duration' => BookingProblem::InvalidDuration,
            'organizer' => BookingProblem::Required,
            'parishes' => BookingProblem::Required,
        ], $problems);
        self::assertSame(0, DB::table('bookings')->count());
    }

    #[Requirement('FR-EVT-006')]
    #[Requirement('FR-EVT-029')]
    public function test_times_that_cannot_be_read_or_end_too_early_are_refused_on_their_field(): void
    {
        $account = $this->creator();
        self::assertSame(['start' => BookingProblem::InvalidTime, 'end' => BookingProblem::InvalidTime], $this->problems($this->bookings->create($this->event(['start' => '20.12.2026 17:00', 'end' => '2026-02-30 10:00']), $account)));
        self::assertSame(['end' => BookingProblem::EndNotAfterStart], $this->problems($this->bookings->create($this->event(['end' => '2026-12-20 17:00']), $account)));
        self::assertSame(['end' => BookingProblem::EndNotAfterStart], $this->problems($this->bookings->create($this->event(['end' => '2026-12-20 16:59']), $account)));
        self::assertSame(['end' => BookingProblem::Required], $this->problems($this->bookings->create($this->event(['end' => ' ']), $account)));
        self::assertSame(['duration' => BookingProblem::InvalidDuration], $this->problems($this->bookings->create($this->event(['end' => null, 'durationMinutes' => BookingRules::DURATION_MINUTES + 1]), $account)));
        self::assertIsInt($this->bookings->create($this->event(['end' => null, 'durationMinutes' => BookingRules::DURATION_MINUTES]), $account));
    }

    #[Requirement('FR-EVT-013')]
    #[Requirement('FR-EVT-018')]
    #[Requirement('FR-EVT-019')]
    #[Requirement('FR-ADM-011')]
    #[Requirement('FR-ADM-013')]
    public function test_references_must_exist_and_be_active_unless_the_booking_already_held_them(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        self::assertSame(['organizer' => BookingProblem::UnknownPerson], $this->problems($this->bookings->create($this->event(['organizer' => 999]), $account)));
        self::assertSame(['parishes' => BookingProblem::UnknownParish], $this->problems($this->bookings->create($this->event(['parishes' => [999]]), $account)));
        self::assertSame(['rooms' => BookingProblem::UnknownResource, 'equipment' => BookingProblem::UnknownResource], $this->problems($this->bookings->create($this->event(['rooms' => [999], 'equipment' => [999]]), $account)));

        $booking = $this->created($this->event(['equipment' => [$this->beamer]]), $account);
        $catalog = $this->app->make(ResourceCatalog::class);
        $catalog->setActive(ResourceKind::Room, $this->saal, false);
        $catalog->setActive(ResourceKind::Equipment, $this->beamer, false);
        $this->app->make(Parishes::class)->setActive($this->baden, false);

        self::assertSame(
            ['parishes' => BookingProblem::InactiveParish, 'rooms' => BookingProblem::InactiveResource, 'equipment' => BookingProblem::InactiveResource],
            $this->problems($this->bookings->create($this->event(['parishes' => [$this->baden], 'equipment' => [$this->beamer]]), $account)),
        );
        self::assertNull($this->bookings->update($booking->id, $this->event(['title' => 'Konzert', 'equipment' => [$this->beamer]]), $account), 'Resources the booking holds stay allowed.');
        self::assertSame('Konzert', $this->bookings->find($booking->id)?->title);
    }

    #[Requirement('FR-EVT-030')]
    public function test_a_save_that_resembles_a_booking_is_refused_once_and_goes_through_when_confirmed(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        $first = $this->created($this->event(['rooms' => []]), $account)->id;
        $other = $this->created($this->event(['rooms' => [], 'parishes' => [$this->baden]]), $account)->id;
        $before = DB::table('bookings')->count();

        $refused = $this->bookings->create($this->event(['title' => ' adventsKONZERT ', 'rooms' => [], 'parishes' => [$this->martin, $this->baden]]), $account);
        self::assertInstanceOf(BookingProblems::class, $refused);
        self::assertSame(['duplicates' => BookingProblem::Resembles], $refused->fields);
        self::assertSame([$first, $other], $refused->duplicates);
        self::assertSame(["duplicate:{$first}", "duplicate:{$other}"], $refused->confirmations());
        self::assertTrue($refused->confirmable());
        self::assertSame($before, DB::table('bookings')->count(), 'The warning comes before anything is written.');

        $half = $this->bookings->create($this->event(['rooms' => [], 'parishes' => [$this->martin, $this->baden], 'confirmed' => ["duplicate:{$first}"]]), $account);
        self::assertInstanceOf(BookingProblems::class, $half);
        self::assertSame([$other], $half->duplicates, 'A resembling booking that was not shown is not confirmed.');

        $third = $this->bookings->create($this->event(['rooms' => [], 'parishes' => [$this->martin, $this->baden], 'confirmed' => $refused->confirmations()]), $account);
        self::assertIsInt($third);

        self::assertIsInt($this->bookings->create($this->event(['rooms' => [], 'start' => '2026-12-20 17:01', 'end' => '2026-12-20 19:30']), $account), 'Another start does not resemble.');
        self::assertIsInt($this->bookings->create($this->event(['rooms' => [], 'title' => 'Adventskonzert II']), $account), 'Another title does not resemble.');
    }

    #[Requirement('FR-EVT-030')]
    public function test_a_change_is_compared_only_when_title_start_or_parishes_change_and_never_with_cancelled_or_deleted_bookings(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings)]);
        $first = $this->created($this->event(['rooms' => []]), $account)->id;
        $second = $this->created($this->event(['rooms' => [], 'title' => 'Probe']), $account)->id;

        self::assertSame(['duplicates' => BookingProblem::Resembles], $this->problems($this->bookings->update($second, $this->event(['rooms' => []]), $account)));
        self::assertNull($this->bookings->update($second, $this->event(['rooms' => [], 'confirmed' => ["duplicate:{$first}"]]), $account));
        self::assertNull($this->bookings->update($second, $this->event(['rooms' => [], 'topic' => 'Musik']), $account), 'An edit that keeps title, start and parishes is not compared again.');
        self::assertNull($this->bookings->update($first, $this->event(['rooms' => [], 'description' => 'Mit Chor.']), $account), 'A booking never resembles itself.');

        self::assertNull($this->bookings->update($second, $this->event(['rooms' => [], 'status' => EventStatus::Cancelled]), $account));
        self::assertTrue($this->bookings->delete($first, $account));
        self::assertIsInt($this->bookings->create($this->event(['rooms' => []]), $account), 'Cancelled and deleted bookings are not compared.');
    }

    #[Requirement('FR-EVT-002')]
    #[Requirement('FR-EVT-008')]
    public function test_a_rental_and_a_blocked_period_carry_their_own_fields_and_keep_their_kind(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::MaintainResources)]);
        self::assertSame(
            ['rental_status' => BookingProblem::Required, 'renter' => BookingProblem::Required, 'parishes' => BookingProblem::Required],
            $this->problems($this->bookings->create(new BookingDraft(BookingKind::Rental, 'Geburtstag', '2026-12-19 10:00', '2026-12-19 14:00'), $account)),
        );
        $rental = $this->created(new BookingDraft(BookingKind::Rental, 'Geburtstag', '2026-12-19 10:00', '2026-12-19 14:00', status: EventStatus::Planned, organizer: $this->anna, rentalStatus: $this->catalogId(RentalStatus::Requested), externalPartyName: 'Familie Huber', externalPartyContact: "Tel. 056 000 00 00\n", parishes: [$this->martin], rooms: [$this->saal]), $account);
        self::assertSame([null, null, $this->catalogId(RentalStatus::Requested), 'Familie Huber', 'Tel. 056 000 00 00'], [$rental->status, $rental->organizer, $rental->rentalStatus, $rental->externalPartyName, $rental->externalPartyContact]);

        self::assertSame(
            ['block_reason' => BookingProblem::Required, 'rooms' => BookingProblem::ResourceRequired],
            $this->problems($this->bookings->create(new BookingDraft(BookingKind::BlockedPeriod, 'Umbau', '2027-01-04 00:00', '2027-01-10 00:00'), $account)),
        );
        $blocked = $this->created(new BookingDraft(BookingKind::BlockedPeriod, 'Umbau', '2027-01-04 00:00', '2027-01-10 00:00', rentalStatus: $this->catalogId(RentalStatus::Confirmed), blockReason: $this->catalogId(BlockReason::Renovation), blockNote: 'Boden', equipment: [$this->beamer]), $account);
        self::assertSame([$this->catalogId(BlockReason::Renovation), 'Boden', null, [], [$this->beamer]], [$blocked->blockReason, $blocked->blockNote, $blocked->rentalStatus, $blocked->parishes, $blocked->equipment]);

        self::assertSame(['block_reason' => BookingProblem::Required], $this->problems($this->bookings->update($blocked->id, $this->event(['title' => 'Umbau Saal', 'parishes' => []]), $account)), 'The kind stays, so the reason is still required.');
        self::assertNull($this->bookings->update($blocked->id, $this->event(['title' => 'Umbau Saal', 'parishes' => [], 'blockReason' => $this->catalogId(BlockReason::Other)]), $account));
        $updated = $this->bookings->find($blocked->id);
        self::assertSame([BookingKind::BlockedPeriod, 'Umbau Saal', null, null, $this->catalogId(BlockReason::Other)], [$updated?->kind, $updated?->title, $updated?->status, $updated?->organizer, $updated?->blockReason], 'The event fields are ignored.');
    }

    #[Requirement('FR-EVT-024')]
    #[Requirement('FR-EVT-025')]
    #[Requirement('FR-EVT-026')]
    public function test_a_change_updates_who_changed_it_last_and_an_unchanged_save_writes_nothing(): void
    {
        $creator = $this->creator();
        $booking = $this->created($this->event(), $creator);
        $editor = $this->account([new Grant(Permission::EditAllBookings)]);

        $this->clock->advance(new DateInterval('PT1H'));
        self::assertNull($this->bookings->update($booking->id, $this->event(['status' => EventStatus::Confirmed]), $editor));
        $same = $this->bookings->find($booking->id);
        self::assertSame([$creator, '2026-12-06 09:00'], [$same?->lastChangedBy, $same?->lastChangedAt->format('Y-m-d H:i')]);

        self::assertNull($this->bookings->update($booking->id, $this->event(['status' => EventStatus::Cancelled]), $editor));
        $cancelled = $this->bookings->find($booking->id);
        self::assertSame([EventStatus::Cancelled, $editor, '2026-12-06 10:00', $creator, $booking->id], [$cancelled?->status, $cancelled?->lastChangedBy, $cancelled?->lastChangedAt->format('Y-m-d H:i'), $cancelled?->createdBy, $cancelled?->id]);
        self::assertSame([$this->saal], $cancelled?->rooms, 'A cancelled event keeps its resources.');

        $this->clock->advance(new DateInterval('PT1H'));
        self::assertNull($this->bookings->update($booking->id, $this->event(['status' => EventStatus::Planned, 'rooms' => [], 'equipment' => [$this->beamer]]), $editor));
        $back = $this->bookings->find($booking->id);
        self::assertSame([EventStatus::Planned, [], [$this->beamer], '2026-12-06 11:00'], [$back?->status, $back?->rooms, $back?->equipment, $back?->lastChangedAt->format('Y-m-d H:i')]);

        $this->clock->advance(new DateInterval('PT1H'));
        self::assertNull($this->bookings->update($booking->id, $this->event(['status' => EventStatus::Planned, 'rooms' => [], 'equipment' => [$this->beamer], 'parishes' => [$this->martin, $this->baden]]), $editor));
        self::assertSame('2026-12-06 12:00', $this->bookings->find($booking->id)?->lastChangedAt->format('Y-m-d H:i'), 'A changed link alone is a change.');
    }

    #[Requirement('FR-EVT-032')]
    #[Requirement('FR-EVT-033')]
    #[Requirement('FR-EVT-034')]
    #[Requirement('FR-EVT-036')]
    public function test_the_creator_the_organizer_and_the_holders_of_edit_all_edit_a_booking(): void
    {
        $creator = $this->creator();
        $booking = $this->created($this->event(), $creator);
        $rental = $this->created(new BookingDraft(BookingKind::Rental, 'Geburtstag', '2026-12-19 10:00', '2026-12-19 14:00', rentalStatus: $this->catalogId(RentalStatus::Requested), externalPartyName: 'Familie Huber', parishes: [$this->martin]), $creator);

        $organizer = $this->account([new Grant(Permission::EditOwnBookings, [$this->martin])], $this->anna);
        $beat = $this->app->make(People::class)->register('Beat', 'Huber', null);
        $other = $this->created($this->event(['organizer' => $beat, 'start' => '2026-12-21 17:00', 'end' => '2026-12-21 19:30']), $creator);
        $organizerElsewhere = $this->account([new Grant(Permission::EditOwnBookings, [$this->baden])], $beat);
        $stranger = $this->account([new Grant(Permission::EditOwnBookings)]);
        $administrator = $this->account([new Grant(Permission::EditAllBookings)]);
        $extended = $this->account([new Grant(Permission::EditAllBookings, [$this->martin])]);
        $extendedElsewhere = $this->account([new Grant(Permission::EditAllBookings, [$this->baden])]);
        $tenantAdministrator = $this->account([new Grant(Permission::AdministerTenant)]);

        $access = fn (Booking $b, int $account): array => [$this->bookings->access($b, $account)->edit, $this->bookings->access($b, $account)->missing];
        self::assertSame([true, null], $access($booking, $creator));
        self::assertSame([true, null], $access($booking, $organizer));
        self::assertSame([false, Permission::EditOwnBookings], $access($other, $organizerElsewhere));
        self::assertSame([false, Permission::EditAllBookings], $access($booking, $organizerElsewhere));
        self::assertSame([false, Permission::EditAllBookings], $access($booking, $stranger));
        self::assertSame([true, null], $access($booking, $administrator));
        self::assertSame([true, null], $access($booking, $extended));
        self::assertSame([false, Permission::EditAllBookings], $access($booking, $extendedElsewhere));
        self::assertSame([true, null], $access($rental, $administrator));
        self::assertSame([false, Permission::EditAllBookings], $access($rental, $extended), 'An extended editor edits events only.');

        self::assertFalse($this->bookings->access($booking, $stranger)->internal);
        self::assertTrue($this->bookings->access($booking, $organizer)->internal);
        self::assertTrue($this->bookings->access($booking, $tenantAdministrator)->internal, 'Tenant administrators read internal remarks.');
        self::assertFalse($this->bookings->access($booking, $tenantAdministrator)->edit);

        self::assertSame(['parishes' => BookingProblem::NotPermitted], $this->problems($this->bookings->update($booking->id, $this->event(['title' => 'X']), $stranger)));
        self::assertSame(['parishes' => BookingProblem::NotPermitted], $this->problems($this->bookings->update($booking->id, $this->event(['parishes' => [$this->baden]]), $extended)), 'An edit may not move the booking out of reach.');
        self::assertNull($this->bookings->update($booking->id, $this->event(['parishes' => [$this->martin, $this->baden]]), $extended));
        self::assertSame('Adventskonzert', $this->bookings->find($booking->id)?->title);
    }

    #[Requirement('FR-EVT-028')]
    public function test_creating_needs_the_create_permission_for_every_parish_of_the_booking(): void
    {
        $martinOnly = $this->account([new Grant(Permission::CreateBookings, [$this->martin])]);
        $nobody = $this->account([]);

        self::assertIsInt($this->bookings->create($this->event(), $martinOnly));
        self::assertSame(['parishes' => BookingProblem::NotPermitted], $this->problems($this->bookings->create($this->event(['parishes' => [$this->martin, $this->baden]]), $martinOnly)));
        self::assertSame(['kind' => BookingProblem::NotPermitted], $this->problems($this->bookings->create(new BookingDraft(BookingKind::BlockedPeriod, 'Umbau', '2027-01-04 00:00', '2027-01-10 00:00', blockReason: $this->catalogId(BlockReason::Repair), rooms: [$this->saal]), $martinOnly)), 'A blocked period needs the permission to maintain resources.');
        self::assertTrue($this->bookings->mayCreate($martinOnly));
        self::assertTrue($this->bookings->mayCreate($this->creator()));
        self::assertFalse($this->bookings->mayCreate($nobody));

        $this->app->make(Parishes::class)->setActive($this->martin, false);
        self::assertFalse($this->bookings->mayCreate($martinOnly), 'A grant for an inactive parish creates nothing.');
    }

    #[Requirement('FR-EVT-027')]
    #[Requirement('FR-EVT-003')]
    public function test_a_booking_entered_in_error_is_deleted_by_the_delete_permission_and_its_identifier_stays_taken(): void
    {
        $creator = $this->creator();
        $booking = $this->created($this->event(), $creator);
        $deleter = $this->account([new Grant(Permission::DeleteBookings, [$this->martin])]);
        $elsewhere = $this->account([new Grant(Permission::DeleteBookings, [$this->baden])]);

        self::assertFalse($this->bookings->access($booking, $creator)->delete, 'Deleting is not part of the edit right.');
        self::assertFalse($this->bookings->delete($booking->id, $creator));
        self::assertFalse($this->bookings->delete($booking->id, $elsewhere));
        self::assertTrue($this->bookings->delete($booking->id, $deleter));

        $deleted = $this->bookings->find($booking->id);
        self::assertSame([$deleter, '2026-12-06 09:00'], [$deleted?->deletedBy, $deleted?->deletedAt?->format('Y-m-d H:i')]);
        self::assertSame([], $this->bookings->all());
        self::assertFalse($this->bookings->access($deleted ?? self::fail(), $deleter)->delete);
        self::assertFalse($this->bookings->access($deleted, $creator)->edit);
        self::assertFalse($this->bookings->delete($booking->id, $deleter));

        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'bookings.booking-deleted'), 1, 10)->records;
        self::assertCount(1, $records);
        self::assertSame([(string) $booking->id, ['title' => 'Adventskonzert', 'kind' => 'event']], [$records[0]->subjectId, $records[0]->before]);

        $next = $this->created($this->event(), $creator);
        self::assertGreaterThan($booking->id, $next->id);
    }

    public function test_an_unknown_booking_is_refused(): void
    {
        $account = $this->creator();
        self::assertNull($this->bookings->find(999));
        foreach ([fn () => $this->bookings->update(999, $this->event(), $account), fn () => $this->bookings->delete(999, $account)] as $change) {
            try {
                $change();
                self::fail('An unknown booking was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    #[Requirement('FR-EVT-001')]
    public function test_every_kind_comes_in_one_list_by_start(): void
    {
        $account = $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::MaintainResources)]);
        $late = $this->created($this->event(['start' => '2026-12-24 22:00', 'end' => '2026-12-25 01:00']), $account);
        $early = $this->created(new BookingDraft(BookingKind::BlockedPeriod, 'Reinigung', '2026-12-01 08:00', '2026-12-01 12:00', blockReason: $this->catalogId(BlockReason::Cleaning), rooms: [$this->saal]), $account);
        $same = $this->created(new BookingDraft(BookingKind::Rental, 'Geburtstag', '2026-12-24 22:00', '2026-12-24 23:00', rentalStatus: $this->catalogId(RentalStatus::Confirmed), externalPartyName: 'Familie Huber', parishes: [$this->baden]), $account);

        self::assertSame(
            [[$early->id, 'blocked_period'], [$late->id, 'event'], [$same->id, 'rental']],
            array_map(static fn (Booking $b): array => [$b->id, $b->kind->value], $this->bookings->all()),
        );
    }
}
