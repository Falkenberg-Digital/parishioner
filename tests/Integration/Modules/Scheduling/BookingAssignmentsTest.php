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
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ServiceCarries;
use App\Modules\Scheduling\Domain\BookingRights;
use App\Modules\Scheduling\Domain\BookingRules;
use App\Modules\Scheduling\Infrastructure\BookingTable;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Contributors, role assignments, services, the collection and the publication flags (ADR-0052). */
#[CoversClass(BookingTable::class)]
#[CoversClass(BookingAssignment::class)]
#[CoversClass(Booking::class)]
#[CoversClass(BookingDraft::class)]
#[UsesClass(BookingProblems::class)]
#[UsesClass(BookingRules::class)]
#[UsesClass(BookingRights::class)]
final class BookingAssignmentsTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private Bookings $bookings;

    private BookingCatalogs $catalogs;

    private int $account;

    private int $martin;

    private int $anna;

    private int $beat;

    private int $clara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-06 09:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $this->catalogs = $this->app->make(BookingCatalogs::class);
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->martin = $martin;
        $people = $this->app->make(People::class);
        $this->anna = $people->register('Anna', 'Muster', null);
        $this->beat = $people->register('Beat', 'Keller', null);
        $this->clara = $people->register('Clara', 'Huber', null);
        $this->account = AccountFactory::new()->create()->id;
        $this->app->make(Permissions::class)->replace($this->account, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::MaintainResources)]);
    }

    private function entry(CatalogKind $kind, string $key): int
    {
        foreach ($this->catalogs->entries($kind) as $entry) {
            if ($entry->key === $key) {
                return $entry->id;
            }
        }
        self::fail("No {$kind->value} {$key}.");
    }

    /** @param array<string, mixed> $changes */
    private function draft(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Gottesdienst',
            'start' => '2026-12-20 10:00',
            'end' => '2026-12-20 11:00',
            'organizer' => $this->anna,
            'parishes' => [$this->martin],
            ...$changes,
        ]);
    }

    private function created(BookingDraft $draft): Booking
    {
        $id = $this->bookings->create($draft, $this->account);
        self::assertIsInt($id);

        return $this->bookings->find($id) ?? self::fail('Not stored.');
    }

    /** @return array<string, BookingProblem> */
    private function problems(int|BookingProblems|null $result): array
    {
        self::assertInstanceOf(BookingProblems::class, $result);

        return $result->fields;
    }

    /** @return list<array{int, ?int, ?string}> */
    private static function rows(array $assignments): array
    {
        return array_map(static fn (BookingAssignment $a): array => [$a->entry, $a->person, $a->note], $assignments);
    }

    #[Requirement('FR-EVT-014')]
    #[Requirement('FR-EVT-015')]
    #[Requirement('FR-EVT-016')]
    #[Requirement('FR-EVT-017')]
    #[Requirement('FR-EVT-043')]
    #[Requirement('FR-EVT-044')]
    public function test_an_event_keeps_its_contributors_roles_and_services_in_the_order_given(): void
    {
        $reader = $this->entry(CatalogKind::Role, 'reader');
        $organist = $this->entry(CatalogKind::Role, 'organist');
        $collection = $this->entry(CatalogKind::Service, 'collection');
        $catering = $this->entry(CatalogKind::Service, 'catering');

        $booking = $this->created($this->draft([
            'contributors' => [$this->clara, $this->beat, $this->clara],
            'roles' => [
                new BookingAssignment($reader, $this->beat, ' Erste Lesung '),
                new BookingAssignment($organist),
                new BookingAssignment($reader, $this->clara),
                new BookingAssignment($organist),
            ],
            'services' => [
                new BookingAssignment($collection, $this->clara, 'Für die Winterhilfe'),
                new BookingAssignment($catering, null, "Apéro\r\nnach dem Gottesdienst"),
            ],
        ]));

        self::assertSame([$this->beat, $this->clara], $booking->contributors, 'Each person once, by identifier.');
        self::assertSame([
            [$reader, $this->beat, 'Erste Lesung'],
            [$organist, null, null],
            [$reader, $this->clara, null],
            [$organist, null, null],
        ], self::rows($booking->roles), 'A role may be held by several persons and stay unfilled more than once.');
        self::assertSame([
            [$collection, $this->clara, 'Für die Winterhilfe'],
            [$catering, null, "Apéro\nnach dem Gottesdienst"],
        ], self::rows($booking->services), 'A collection names its responsible person and its purpose; a service may be unassigned.');
    }

    #[Requirement('FR-EVT-015')]
    #[Requirement('FR-EVT-016')]
    public function test_assignments_are_changed_removed_and_reordered_by_a_save(): void
    {
        $reader = $this->entry(CatalogKind::Role, 'reader');
        $sacristan = $this->entry(CatalogKind::Role, 'sacristan');
        $booking = $this->created($this->draft([
            'contributors' => [$this->beat],
            'roles' => [new BookingAssignment($reader, $this->beat), new BookingAssignment($sacristan, $this->clara)],
            'services' => [new BookingAssignment($this->entry(CatalogKind::Service, 'childcare'))],
        ]));

        self::assertNull($this->bookings->update($booking->id, $this->draft([
            'contributors' => [$this->clara],
            'roles' => [new BookingAssignment($sacristan, $this->anna, 'Schlüssel'), new BookingAssignment($reader, $this->beat)],
        ]), $this->account));
        $saved = $this->bookings->find($booking->id) ?? self::fail('Gone.');

        self::assertSame([$this->clara], $saved->contributors);
        self::assertSame([[$sacristan, $this->anna, 'Schlüssel'], [$reader, $this->beat, null]], self::rows($saved->roles));
        self::assertSame([], $saved->services);
    }

    #[Requirement('FR-EVT-015')]
    public function test_a_save_that_changes_only_an_assignment_records_the_change(): void
    {
        $reader = $this->entry(CatalogKind::Role, 'reader');
        $booking = $this->created($this->draft(['roles' => [new BookingAssignment($reader)]]));
        $later = AccountFactory::new()->create(['person_id' => $this->anna])->id;
        $this->app->make(Permissions::class)->replace($later, [new Grant(Permission::EditOwnBookings)]);

        self::assertNull($this->bookings->update($booking->id, $this->draft(['roles' => [new BookingAssignment($reader)]]), $later));
        self::assertSame($this->account, ($this->bookings->find($booking->id) ?? self::fail('Gone.'))->lastChangedBy, 'An unchanged save writes nothing.');

        self::assertNull($this->bookings->update($booking->id, $this->draft(['roles' => [new BookingAssignment($reader, $this->beat)]]), $later));
        self::assertSame($later, ($this->bookings->find($booking->id) ?? self::fail('Gone.'))->lastChangedBy);
    }

    #[Requirement('FR-EVT-015')]
    #[Requirement('FR-EVT-029')]
    public function test_a_person_holds_a_role_once(): void
    {
        $reader = $this->entry(CatalogKind::Role, 'reader');

        self::assertSame(['roles' => BookingProblem::DuplicateAssignment], $this->problems($this->bookings->create($this->draft([
            'roles' => [new BookingAssignment($reader, $this->beat), new BookingAssignment($reader, $this->beat)],
        ]), $this->account)));
    }

    #[Requirement('FR-EVT-028')]
    #[Requirement('FR-EVT-029')]
    public function test_unknown_entries_and_persons_and_long_notes_are_refused_on_their_field(): void
    {
        $reader = $this->entry(CatalogKind::Role, 'reader');
        $catering = $this->entry(CatalogKind::Service, 'catering');

        self::assertSame([
            'roles' => BookingProblem::UnknownEntry,
            'services' => BookingProblem::UnknownPerson,
            'contributors' => BookingProblem::UnknownPerson,
        ], $this->problems($this->bookings->create($this->draft([
            'contributors' => [$this->beat, 999999],
            'roles' => [new BookingAssignment($reader), new BookingAssignment(999999)],
            'services' => [new BookingAssignment($catering, 999999)],
        ]), $this->account)));
        self::assertSame([
            'roles' => BookingProblem::TooLong,
            'services' => BookingProblem::TooLong,
        ], $this->problems($this->bookings->create($this->draft([
            'roles' => [new BookingAssignment($reader, null, str_repeat('a', Bookings::ROLE_NOTE_LENGTH + 1))],
            'services' => [new BookingAssignment($catering, null, str_repeat('a', Bookings::SERVICE_NOTE_LENGTH + 1))],
        ]), $this->account)));
        self::assertSame([
            [$reader, null, str_repeat('a', Bookings::ROLE_NOTE_LENGTH)],
            [$catering, null, str_repeat('a', Bookings::SERVICE_NOTE_LENGTH)],
        ], [...self::rows($this->created($this->draft([
            'roles' => [new BookingAssignment($reader, null, str_repeat('a', Bookings::ROLE_NOTE_LENGTH))],
        ]))->roles), ...self::rows($this->created($this->draft([
            'title' => 'Andacht',
            'services' => [new BookingAssignment($catering, null, str_repeat('a', Bookings::SERVICE_NOTE_LENGTH))],
        ]))->services)], 'A note at its limit is stored.');
    }

    #[Requirement('FR-EVT-043')]
    #[Requirement('FR-EVT-044')]
    #[Requirement('FR-ADM-017')]
    public function test_a_deactivated_entry_stays_where_it_is_held_but_is_offered_for_nothing_new(): void
    {
        $reader = $this->entry(CatalogKind::Role, 'reader');
        $added = $this->catalogs->addService('Blumenschmuck', ServiceCarries::Person);
        self::assertIsInt($added);
        $booking = $this->created($this->draft([
            'roles' => [new BookingAssignment($reader, $this->beat)],
            'services' => [new BookingAssignment($added)],
        ]));
        $this->catalogs->setActive(CatalogKind::Role, $reader, false);
        $this->catalogs->setActive(CatalogKind::Service, $added, false);

        self::assertNull($this->bookings->update($booking->id, $this->draft([
            'title' => 'Gottesdienst mit Chor',
            'roles' => [new BookingAssignment($reader, $this->clara)],
            'services' => [new BookingAssignment($added, $this->anna)],
        ]), $this->account), 'The booking already held both entries.');
        self::assertSame([
            'roles' => BookingProblem::InactiveEntry,
            'services' => BookingProblem::InactiveEntry,
        ], $this->problems($this->bookings->create($this->draft([
            'roles' => [new BookingAssignment($reader)],
            'services' => [new BookingAssignment($added)],
        ]), $this->account)));
        self::assertContainsOnlyInstancesOf(CatalogEntry::class, $this->catalogs->entries(CatalogKind::Role));
    }

    #[Requirement('FR-EVT-020')]
    #[Requirement('FR-EVT-002')]
    public function test_events_and_rentals_carry_publication_flags_and_other_kinds_ignore_the_people_and_tasks(): void
    {
        $event = $this->created($this->draft(['publishWebsite' => true, 'publishNoticeBoard' => true]));
        self::assertSame([true, false, true], [$event->publishWebsite, $event->publishLocalPress, $event->publishNoticeBoard]);

        self::assertNull($this->bookings->update($event->id, $this->draft(['publishLocalPress' => true]), $this->account));
        $changed = $this->bookings->find($event->id) ?? self::fail('Gone.');
        self::assertSame([false, true, false], [$changed->publishWebsite, $changed->publishLocalPress, $changed->publishNoticeBoard], 'Each flag is set and cleared by a save.');

        $everything = [
            'contributors' => [$this->beat],
            'roles' => [new BookingAssignment($this->entry(CatalogKind::Role, 'reader'), $this->beat)],
            'services' => [new BookingAssignment($this->entry(CatalogKind::Service, 'catering'))],
            'publishWebsite' => true,
            'publishLocalPress' => true,
            'publishNoticeBoard' => true,
        ];
        $rental = $this->created($this->draft(['kind' => BookingKind::Rental, 'title' => 'Geburtstag', 'rentalStatus' => $this->catalogId(RentalStatus::Requested), 'externalPartyName' => 'Familie Huber', ...$everything]));
        self::assertSame([[], [], []], [$rental->contributors, $rental->roles, $rental->services]);
        self::assertSame([true, true, true], [$rental->publishWebsite, $rental->publishLocalPress, $rental->publishNoticeBoard]);

        $beamer = $this->app->make(ResourceCatalog::class)->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($beamer);
        $blocked = $this->created($this->draft(['kind' => BookingKind::BlockedPeriod, 'blockReason' => $this->catalogId(BlockReason::Repair), 'equipment' => [$beamer], ...$everything]));
        self::assertSame([[], [], []], [$blocked->contributors, $blocked->roles, $blocked->services]);
        self::assertSame([false, false, false], [$blocked->publishWebsite, $blocked->publishLocalPress, $blocked->publishNoticeBoard], 'A blocked period is never published.');
    }

    private function area(string $name, AreaLayer $layer = AreaLayer::Website, ?int $parent = null): int
    {
        $id = $this->catalogs->addArea($name, $layer, $parent);
        self::assertIsInt($id);

        return $id;
    }

    #[Requirement('FR-EVT-021')]
    public function test_a_booking_carries_any_number_of_publication_areas_with_or_instead_of_sub_areas(): void
    {
        $services = $this->area('Gottesdienste');
        $family = $this->area('Familien', AreaLayer::Website, $services);
        $letter = $this->area('Wochenbrief', AreaLayer::Newsletter);

        $none = $this->created($this->draft());
        $all = $this->created($this->draft(['title' => 'Familienfeier', 'publicationAreas' => [$letter, $family, $services, $family]]));
        $sub = $this->created($this->draft(['title' => 'Krabbelfeier', 'publicationAreas' => [$family]]));

        self::assertSame([], $none->publicationAreas);
        self::assertSame([$services, $family, $letter], $all->publicationAreas);
        self::assertSame([$family], $sub->publicationAreas);

        self::assertNull($this->bookings->update($all->id, $this->draft(['title' => 'Familienfeier', 'publicationAreas' => [$services]]), $this->account));
        self::assertSame([$services], $this->bookings->find($all->id)?->publicationAreas);
    }

    #[Requirement('FR-EVT-021')]
    #[Requirement('FR-ADM-018')]
    public function test_an_unknown_or_deactivated_area_is_refused_unless_the_booking_carries_it(): void
    {
        $services = $this->area('Gottesdienste');
        $held = $this->created($this->draft(['publicationAreas' => [$services]]));
        self::assertNull($this->catalogs->setActive(CatalogKind::PublicationArea, $services, false));

        self::assertSame(['publication_areas' => BookingProblem::UnknownEntry], $this->problems($this->bookings->create($this->draft(['title' => 'Vesper', 'publicationAreas' => [9999]]), $this->account)));
        self::assertSame(['publication_areas' => BookingProblem::InactiveEntry], $this->problems($this->bookings->create($this->draft(['title' => 'Vesper', 'publicationAreas' => [$services]]), $this->account)));
        self::assertNull($this->bookings->update($held->id, $this->draft(['title' => 'Hochamt', 'publicationAreas' => [$services]]), $this->account));
        self::assertSame([$services], $this->bookings->find($held->id)?->publicationAreas);
    }

    #[Requirement('FR-EVT-021')]
    public function test_a_rental_carries_publication_areas_too(): void
    {
        $services = $this->area('Gottesdienste');
        $rental = $this->created($this->draft(['kind' => BookingKind::Rental, 'title' => 'Geburtstag im Saal', 'rentalStatus' => $this->catalogId(RentalStatus::Requested), 'externalPartyName' => 'Familie Huber', 'publicationAreas' => [$services]]));

        self::assertSame([$services], $rental->publicationAreas);
    }

    private function channel(CatalogKind $kind, string $name): int
    {
        $id = $this->catalogs->addEntry($kind, $name);
        self::assertIsInt($id);

        return $id;
    }

    #[Requirement('FR-EVT-020')]
    #[Requirement('FR-PUB-052')]
    #[Requirement('FR-PUB-058')]
    public function test_an_event_or_a_rental_carries_any_number_of_print_and_advertising_channels(): void
    {
        $bulletin = $this->channel(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $letter = $this->channel(CatalogKind::PrintChannel, 'Wochenbrief');
        $poster = $this->channel(CatalogKind::AdvertisingChannel, 'Plakat');

        $event = $this->created($this->draft(['title' => 'Firmung', 'printChannels' => [$letter, $bulletin, $letter], 'advertisingChannels' => [$poster]]));
        self::assertSame([[$bulletin, $letter], [$poster]], [$event->printChannels, $event->advertisingChannels]);
        $rental = $this->created($this->draft(['kind' => BookingKind::Rental, 'title' => 'Basar', 'rentalStatus' => $this->catalogId(RentalStatus::Requested), 'externalPartyName' => 'Frauenverein', 'printChannels' => [$bulletin]]));
        self::assertSame([$bulletin], $rental->printChannels);

        self::assertNull($this->bookings->update($event->id, $this->draft(['title' => 'Firmung', 'printChannels' => [$bulletin]]), $this->account));
        self::assertSame([[$bulletin], []], [$this->bookings->find($event->id)?->printChannels, $this->bookings->find($event->id)?->advertisingChannels]);
    }

    #[Requirement('FR-PUB-052')]
    #[Requirement('FR-PUB-058')]
    public function test_an_unknown_or_deactivated_channel_is_refused_unless_the_booking_carries_it(): void
    {
        $bulletin = $this->channel(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $poster = $this->channel(CatalogKind::AdvertisingChannel, 'Plakat');
        $held = $this->created($this->draft(['printChannels' => [$bulletin], 'advertisingChannels' => [$poster]]));
        self::assertNull($this->catalogs->setActive(CatalogKind::PrintChannel, $bulletin, false));
        self::assertNull($this->catalogs->setActive(CatalogKind::AdvertisingChannel, $poster, false));

        self::assertSame(['print_channels' => BookingProblem::UnknownEntry], $this->problems($this->bookings->create($this->draft(['title' => 'Vesper', 'printChannels' => [9999]]), $this->account)));
        self::assertSame(['print_channels' => BookingProblem::InactiveEntry], $this->problems($this->bookings->create($this->draft(['title' => 'Vesper', 'printChannels' => [$bulletin]]), $this->account)));
        self::assertSame(['advertising_channels' => BookingProblem::InactiveEntry], $this->problems($this->bookings->create($this->draft(['title' => 'Vesper', 'advertisingChannels' => [$poster]]), $this->account)));
        self::assertNull($this->bookings->update($held->id, $this->draft(['title' => 'Hochamt', 'printChannels' => [$bulletin], 'advertisingChannels' => [$poster]]), $this->account));
        self::assertSame([$bulletin], $this->bookings->find($held->id)?->printChannels);
    }

    #[Requirement('FR-EVT-020')]
    public function test_a_blocked_period_carries_no_channel(): void
    {
        $bulletin = $this->channel(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $beamer = $this->app->make(ResourceCatalog::class)->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($beamer);
        $blocked = $this->created($this->draft(['kind' => BookingKind::BlockedPeriod, 'blockReason' => $this->catalogId(BlockReason::Repair), 'equipment' => [$beamer], 'printChannels' => [$bulletin]]));

        self::assertSame([[], []], [$blocked->printChannels, $blocked->advertisingChannels]);
    }
}
