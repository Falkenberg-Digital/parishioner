<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Scheduling;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\CatalogProblem;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Modules\Scheduling\Domain\CatalogDefaults;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Modules\Scheduling\Infrastructure\CatalogTable;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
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

/**
 * Blocked periods belong to resource maintenance and target one resource; block reasons and rental
 * statuses are catalogs of the tenant; a rental names its renter and is released for invoicing by
 * a permission of its own (ADR-0057).
 */
#[CoversClass(BookingTable::class)]
#[CoversClass(CatalogTable::class)]
final class BlockedPeriodsAndRentalsTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private BookingCatalogs $catalogs;

    private int $martin;

    private int $anna;

    private int $saal;

    private int $foyer;

    private int $beamer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $this->catalogs = $this->app->make(BookingCatalogs::class);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        $foyer = $catalog->addRoom(new RoomDetails($building, $group, 'STM-FOY', 'Foyer'));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->beamer] = [$saal, $foyer, $beamer];
    }

    /** @param list<Grant> $grants */
    private function account(array $grants): int
    {
        $account = AccountFactory::new()->create();
        $this->app->make(Permissions::class)->replace($account->id, $grants);

        return $account->id;
    }

    private function maintainer(): int
    {
        return $this->account([new Grant(Permission::MaintainResources)]);
    }

    private function booker(): int
    {
        return $this->account([new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::DeleteBookings)]);
    }

    /** @param array<string, mixed> $changes */
    private function blocked(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::BlockedPeriod,
            'title' => 'Umbau',
            'start' => '2027-01-04 00:00',
            'end' => '2027-01-10 00:00',
            'blockReason' => $this->catalogId(BlockReason::Renovation),
            'blockNote' => 'Boden',
            'rooms' => [$this->saal],
            ...$changes,
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function rental(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::Rental,
            'title' => 'Geburtstag',
            'start' => '2026-12-19 10:00',
            'end' => '2026-12-19 14:00',
            'rentalStatus' => $this->catalogId(RentalStatus::Requested),
            'externalPartyName' => 'Familie Huber',
            'parishes' => [$this->martin],
            'rooms' => [$this->saal],
            ...$changes,
        ]);
    }

    private function created(BookingDraft $draft, int $account): int
    {
        $id = $this->bookings->create($draft, $account);
        self::assertIsInt($id, 'The booking is saved.');

        return $id;
    }

    /** @return array<string, BookingProblem> */
    private function problems(int|BookingProblems|null $result): array
    {
        self::assertInstanceOf(BookingProblems::class, $result);

        return $result->fields;
    }

    #[Requirement('FR-BKG-028')]
    #[Requirement('FR-BKG-025')]
    public function test_only_the_maintainers_of_resources_create_change_and_remove_a_blocked_period(): void
    {
        $booker = $this->booker();
        $maintainer = $this->maintainer();
        $inParish = $this->account([new Grant(Permission::MaintainResources, [$this->martin])]);

        self::assertSame(['kind' => BookingProblem::NotPermitted], $this->problems($this->bookings->create($this->blocked(), $booker)), 'The booking permissions do not reach blocked periods.');
        self::assertSame(['kind' => BookingProblem::NotPermitted], $this->problems($this->bookings->create($this->blocked(), $inParish)), 'Only a grant for the whole tenant counts.');
        self::assertSame([BookingKind::Event, BookingKind::Rental], $this->bookings->creatableKinds($booker));
        self::assertSame([BookingKind::BlockedPeriod], $this->bookings->creatableKinds($maintainer));

        $id = $this->created($this->blocked(), $maintainer);
        $blocked = $this->bookings->find($id) ?? self::fail('Not stored.');
        $byBooker = $this->bookings->access($blocked, $booker);
        self::assertSame([false, false, Permission::MaintainResources], [$byBooker->edit, $byBooker->delete, $byBooker->missing]);
        self::assertSame(['parishes' => BookingProblem::NotPermitted], $this->problems($this->bookings->update($id, $this->blocked(['end' => '2027-01-08 00:00']), $booker)));
        self::assertFalse($this->bookings->delete($id, $booker));

        self::assertNull($this->bookings->update($id, $this->blocked(['end' => '2027-01-08 00:00', 'rooms' => [$this->foyer]]), $maintainer), 'A maintainer shortens it and moves it to another room.');
        $moved = $this->bookings->find($id) ?? self::fail('Gone.');
        self::assertSame([[$this->foyer], '2027-01-07 23:00', $maintainer], [$moved->rooms, $moved->endsAt->format('Y-m-d H:i'), $moved->lastChangedBy], 'The end is stored in UTC.');
        self::assertTrue($this->bookings->delete($id, $maintainer));
    }

    #[Requirement('FR-BKG-025')]
    public function test_a_blocked_period_of_several_targets_is_one_per_target_and_keeps_one_target(): void
    {
        $maintainer = $this->maintainer();
        $first = $this->created($this->blocked(['rooms' => [$this->saal, $this->foyer], 'equipment' => [$this->beamer]]), $maintainer);

        $all = $this->bookings->all();
        self::assertCount(3, $all);
        self::assertSame(
            [[[$this->saal], []], [[$this->foyer], []], [[], [$this->beamer]]],
            array_map(static fn ($booking): array => [$booking->rooms, $booking->equipment], $all),
        );
        self::assertSame([['Umbau', 'Boden']], array_values(array_unique(array_map(static fn ($booking): array => [$booking->title, $booking->blockNote], $all), SORT_REGULAR)));
        self::assertSame($all[0]->id, $first);

        self::assertSame(['rooms' => BookingProblem::OneTarget], $this->problems($this->bookings->update($first, $this->blocked(['rooms' => [$this->saal, $this->foyer]]), $maintainer)));
    }

    #[Requirement('FR-BKG-025')]
    public function test_creating_several_blocked_periods_is_all_or_none(): void
    {
        $booker = $this->booker();
        $this->created(new BookingDraft(BookingKind::Event, 'Konzert', '2027-01-05 18:00', '2027-01-05 20:00', organizer: $this->anna, status: EventStatus::Confirmed, parishes: [$this->martin], rooms: [$this->foyer]), $booker);

        $result = $this->bookings->create($this->blocked(['rooms' => [$this->saal, $this->foyer]]), $this->maintainer());

        self::assertInstanceOf(BookingProblems::class, $result, 'The foyer is taken, so no block is created.');
        self::assertSame(0, DB::table('bookings')->where('kind', 'blocked_period')->count());
    }

    #[Requirement('FR-BKG-026')]
    public function test_block_reasons_are_a_catalog_and_a_deactivated_reason_stays_on_its_blocks(): void
    {
        self::assertSame(['renovation', 'cleaning', 'repair', 'other'], array_map(static fn ($entry): ?string => $entry->key, $this->catalogs->entries(CatalogKind::BlockReason)));
        $mould = $this->catalogs->addEntry(CatalogKind::BlockReason, 'Schimmel');
        self::assertIsInt($mould);
        self::assertSame(CatalogProblem::NameTaken, $this->catalogs->addEntry(CatalogKind::BlockReason, 'schimmel'));

        $maintainer = $this->maintainer();
        $id = $this->created($this->blocked(['blockReason' => $mould]), $maintainer);
        self::assertNull($this->catalogs->setActive(CatalogKind::BlockReason, $mould, false));

        self::assertNull($this->bookings->update($id, $this->blocked(['blockReason' => $mould, 'blockNote' => 'Wand']), $maintainer), 'A block keeps its deactivated reason.');
        self::assertSame($mould, $this->bookings->find($id)?->blockReason);
        self::assertSame(['block_reason' => BookingProblem::InactiveEntry], $this->problems($this->bookings->create($this->blocked(['blockReason' => $mould]), $maintainer)));
        self::assertSame(['block_reason' => BookingProblem::UnknownEntry], $this->problems($this->bookings->create($this->blocked(['blockReason' => 999999]), $maintainer)));
    }

    #[Requirement('FR-BKG-029')]
    public function test_rental_statuses_are_a_catalog_that_keeps_released_for_invoicing(): void
    {
        self::assertSame(['requested', 'confirmed', 'released_for_invoicing', 'cancelled'], array_map(static fn ($entry): ?string => $entry->key, $this->catalogs->entries(CatalogKind::RentalStatus)));
        self::assertSame(CatalogProblem::Needed, $this->catalogs->setActive(CatalogKind::RentalStatus, $this->catalogId(RentalStatus::ReleasedForInvoicing), false));
        self::assertNull($this->catalogs->setActive(CatalogKind::RentalStatus, $this->catalogId(RentalStatus::Confirmed), false));
        $deposit = $this->catalogs->addEntry(CatalogKind::RentalStatus, 'Anzahlung erhalten');
        self::assertIsInt($deposit);

        $id = $this->created($this->rental(['rentalStatus' => $deposit]), $this->booker());
        self::assertSame($deposit, $this->bookings->find($id)?->rentalStatus);
        self::assertSame(1, DB::table('booking_slots')->where('booking_id', $id)->count(), 'A status the tenant adds holds the resources.');
    }

    #[Requirement('FR-BKG-029')]
    public function test_a_rental_names_its_renter_from_the_directory_or_by_name(): void
    {
        $booker = $this->booker();
        self::assertSame(['renter' => BookingProblem::Required], $this->problems($this->bookings->create($this->rental(['externalPartyName' => '']), $booker)));
        self::assertSame(['renter' => BookingProblem::UnknownPerson], $this->problems($this->bookings->create($this->rental(['externalPartyName' => '', 'renter' => 999999]), $booker)));

        $id = $this->created($this->rental(['externalPartyName' => '', 'renter' => $this->anna]), $booker);
        self::assertSame([$this->anna, null], [$this->bookings->find($id)?->renter, $this->bookings->find($id)?->externalPartyName]);
    }

    #[Requirement('FR-BKG-031')]
    public function test_only_the_holders_of_the_release_permission_release_a_rental_and_the_release_is_audited_once(): void
    {
        $booker = $this->booker();
        $releaser = $this->account([new Grant(Permission::EditAllBookings), new Grant(Permission::ReleaseRentals)]);
        $released = $this->catalogId(RentalStatus::ReleasedForInvoicing);
        $id = $this->created($this->rental(['rentalStatus' => $this->catalogId(RentalStatus::Confirmed)]), $booker);

        self::assertSame(['rental_status' => BookingProblem::NotPermitted], $this->problems($this->bookings->update($id, $this->rental(['rentalStatus' => $released]), $booker)));
        self::assertSame(['rental_status' => BookingProblem::NotPermitted], $this->problems($this->bookings->create($this->rental(['rentalStatus' => $released]), $booker)));

        self::assertNull($this->bookings->update($id, $this->rental(['rentalStatus' => $released]), $releaser));
        self::assertNull($this->bookings->update($id, $this->rental(['rentalStatus' => $released, 'title' => 'Geburtstag Huber']), $releaser), 'Saving it released again changes nothing about the release.');
        self::assertNull($this->bookings->update($id, $this->rental(['rentalStatus' => $released, 'title' => 'Geburtstag Familie Huber']), $booker), 'Others still edit a released rental that stays released.');
        self::assertSame(['rental_status' => BookingProblem::NotPermitted], $this->problems($this->bookings->update($id, $this->rental(['rentalStatus' => $this->catalogId(RentalStatus::Confirmed)]), $booker)), 'Only a releaser takes the release back.');

        $audit = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'bookings.rental-released'), 1, 10)->records;
        self::assertCount(1, $audit);
        self::assertSame([(string) $id, ['rental_status' => $this->catalogId(RentalStatus::Confirmed)], ['rental_status' => $released]], [$audit[0]->subjectId, $audit[0]->before, $audit[0]->after]);
    }

    #[Requirement('FR-BKG-030')]
    #[Requirement('FR-BKG-029')]
    public function test_a_cancelled_rental_holds_nothing_and_a_rental_carries_no_price(): void
    {
        $booker = $this->booker();
        $id = $this->created($this->rental(), $booker);
        self::assertSame(1, DB::table('booking_slots')->where('booking_id', $id)->count());

        self::assertNull($this->bookings->update($id, $this->rental(['rentalStatus' => $this->catalogId(CatalogDefaults::CANCELLED)]), $booker));
        self::assertSame(0, DB::table('booking_slots')->where('booking_id', $id)->count());
        $this->created($this->rental(['title' => 'Taufe']), $booker);

        self::assertSame([], array_values(array_filter(array_keys(get_object_vars($this->bookings->find($id) ?? self::fail('Gone.'))), static fn (string $field): bool => (bool) preg_match('/price|contract|invoice/i', $field))));
    }

    #[Requirement('FR-EVT-021')]
    public function test_a_blocked_period_carries_no_publication_area(): void
    {
        $area = $this->app->make(BookingCatalogs::class)->addArea('Gottesdienste', AreaLayer::Website, null);
        self::assertIsInt($area);

        $id = $this->created($this->blocked(['publicationAreas' => [$area]]), $this->maintainer());

        self::assertSame([], $this->bookings->find($id)?->publicationAreas);
    }
}
