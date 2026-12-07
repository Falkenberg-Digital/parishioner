<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Search;

use App\Adapters\Http\HttpServiceProvider;
use App\Adapters\Http\Search\BookingSource;
use App\Adapters\Http\Search\Catalogue;
use App\Adapters\Http\Search\CriteriaAddress;
use App\Adapters\Http\Search\ListSource;
use App\Adapters\Http\Search\ParishSource;
use App\Adapters\Http\Search\PeopleSource;
use App\Adapters\Http\Search\QuickSearchController;
use App\Adapters\Http\Search\ResourceSource;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\ResultCells;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The quick search in the address of its page (ADR-0082). It is 10 December 2026; the bookings
 * that hold "saal" are, in the order of item 6: by title "Saalputz" (12 December) and "Saalmiete"
 * (February), then the ended "Saal reinigen"; by another text or the room "Saal" the "Chorprobe"
 * (11 December), the "Adventskonzert" (20 December) and the "Umbau" (January), then the ended
 * "Vesper im Herbst".
 */
#[CoversClass(QuickSearchController::class)]
#[CoversClass(BookingSource::class)]
#[CoversClass(PeopleSource::class)]
#[CoversClass(ResourceSource::class)]
#[CoversClass(ListSource::class)]
#[CoversClass(ParishSource::class)]
#[CoversClass(Catalogue::class)]
#[CoversClass(CriteriaAddress::class)]
#[CoversClass(HttpServiceProvider::class)]
final class QuickSearchTest extends TestCase
{
    use CatalogIds;
    use ResultCells;
    use TenantDatabases;

    private const array SAAL = ['Saalputz', 'Saalmiete', 'Saal reinigen', 'Chorprobe', 'Adventskonzert', 'Umbau', 'Vesper im Herbst'];

    private int $martin;

    private int $baden;

    private int $building;

    private int $group;

    private int $saal;

    private int $kapelle;

    private int $anna;

    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        $this->martin = $martin;
        $this->baden = $baden;
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $this->building = $building;
        $this->group = $group;
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        $kapelle = $catalog->addRoom(new RoomDetails($building, $group, 'STM-KAP', 'Kapelle'));
        self::assertIsInt($saal);
        self::assertIsInt($kapelle);
        $this->saal = $saal;
        $this->kapelle = $kapelle;
        self::assertIsInt($catalog->addEquipment(new EquipmentDetails('Beamer', $saal)));

        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->account = $account->id;
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::MaintainResources)]);
        $this->actingAs($account);
        $people = $this->app->make(People::class);
        $this->anna = $people->register('Anna', 'Keller', null);
        $people->register('Peter', 'Saalmann', null);
        $event = ['kind' => 'event', 'organizer' => $this->anna, 'status' => 'planned', 'parishes' => [$martin]];
        foreach ([
            [...$event, 'title' => 'Saalputz', 'start' => '2026-12-12T10:00', 'end' => '2026-12-12T11:00', 'rooms' => [$kapelle]],
            [...$event, 'title' => 'Chorprobe', 'start' => '2026-12-11T19:00', 'end' => '2026-12-11T21:00', 'rooms' => [$saal]],
            [...$event, 'title' => 'Adventskonzert', 'topic' => 'im Saal', 'description' => 'Gäste aus Baden', 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:00', 'parishes' => [$baden]],
            [...$event, 'title' => 'Saal reinigen', 'start' => '2026-11-02T08:00', 'end' => '2026-11-02T09:00'],
            [...$event, 'title' => 'Vesper im Herbst', 'internal_remarks' => 'Saal heizen', 'start' => '2026-10-01T17:00', 'end' => '2026-10-01T18:00', 'parishes' => [$baden]],
            [...$event, 'title' => 'Vesper', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00'],
            ['kind' => 'rental', 'title' => 'Saalmiete', 'start' => '2027-02-01T10:00', 'duration' => 240, 'rental_status' => $this->catalogId(RentalStatus::Requested), 'external_party_name' => 'Familie Huber', 'parishes' => [$martin], 'rooms' => [$saal]],
            ['kind' => 'blocked_period', 'title' => 'Umbau', 'start' => '2027-01-04T00:00', 'end' => '2027-01-10T00:00', 'block_reason' => $this->catalogId(BlockReason::Renovation), 'rooms' => [$saal]],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed> the properties of the page
     */
    private function search(array $query): array
    {
        $props = [];
        $this->get(route('search.index', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('search/Quick');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{kind: string, total: int, page: int, pages: int, size: int, hits: list<array<string, mixed>>, facets: list<array{name: string, values: list<array{value: string, label: ?string, count: int}>}>, criteria: ?string}
     */
    private function found(array $query): array
    {
        $result = $this->search($query)['result'];
        self::assertIsArray($result);

        /** @var array{kind: string, total: int, page: int, pages: int, size: int, hits: list<array<string, mixed>>, facets: list<array{name: string, values: list<array{value: string, label: ?string, count: int}>}>, criteria: ?string} $result */
        return $result;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string> the names found, in their order
     */
    private function names(array $query): array
    {
        return array_map(strval(...), array_column($this->found($query)['hits'], 'name'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, int> the number of hits by value of a filter
     */
    private function offered(array $query, string $filter): array
    {
        foreach ($this->found($query)['facets'] as $facet) {
            if ($facet['name'] === $filter) {
                return array_column($facet['values'], 'count', 'value');
            }
        }
        self::fail("The filter {$filter} is not offered.");
    }

    public function test_the_search_needs_a_session(): void
    {
        auth()->logout();

        $this->get(route('search.index', ['q' => 'saal']))->assertRedirect(route('login'));
    }

    #[Requirement('FR-SRC-024')]
    public function test_a_search_without_text_finds_nothing_and_says_so(): void
    {
        foreach ([[], ['q' => ''], ['q' => ' ,; '], ['q' => '', 'kind' => 'bookings']] as $query) {
            $props = $this->search($query);

            self::assertFalse($props['searched']);
            self::assertSame([], $props['kinds']);
            self::assertSame([], $props['groups']);
            self::assertNull($props['result']);
        }
    }

    #[Requirement('FR-SRC-024')]
    #[Requirement('FR-SRC-025')]
    #[Requirement('FR-SRC-026')]
    public function test_one_text_finds_every_kind_of_content_grouped_by_kind(): void
    {
        $props = $this->search(['q' => 'saal']);

        self::assertTrue($props['searched']);
        self::assertSame(['q' => 'saal', 'kind' => '', 'page' => 1, 'filters' => []], $props['search']);
        self::assertNull($props['result']);
        self::assertSame([['kind' => 'bookings', 'total' => 7], ['kind' => 'people', 'total' => 1], ['kind' => 'resources', 'total' => 1]], $props['kinds']);
        self::assertIsArray($props['groups']);
        self::assertSame(['bookings', 'people', 'resources'], array_column($props['groups'], 'kind'));
        self::assertSame([7, 1, 1], array_column($props['groups'], 'total'));
        // The overview shows the first five of a kind (ADR-0082 item 7).
        self::assertSame(array_slice(self::SAAL, 0, QuickSearchController::OVERVIEW), array_column($props['groups'][0]['hits'], 'name'));
        self::assertSame([['type' => 'person', 'id' => $this->anna + 1, 'name' => 'Peter Saalmann', 'details' => [], 'named' => true, 'start' => null, 'ended' => false, 'tag' => null]], $props['groups'][1]['hits']);
        // The equipment of the room is not called "Saal" itself.
        self::assertSame([['room', 'Saal', ['STM-SAAL', 'Pfarreizentrum']]], array_map(
            static fn (array $hit): array => [$hit['type'], $hit['name'], $hit['details']],
            $props['groups'][2]['hits'],
        ));
    }

    #[Requirement('FR-SRC-026')]
    public function test_the_kind_that_holds_a_match_by_name_comes_first_and_a_kind_without_a_hit_is_not_offered(): void
    {
        // The parish and its built-in list are called Baden; the booking only mentions it.
        // The kinds keep their fixed order where they are offered to choose from (ADR-0082 item 4).
        $props = $this->search(['q' => 'baden']);

        self::assertSame([['kind' => 'bookings', 'total' => 1], ['kind' => 'lists', 'total' => 1], ['kind' => 'parishes', 'total' => 1]], $props['kinds']);
        self::assertIsArray($props['groups']);
        self::assertSame(['lists', 'parishes', 'bookings'], array_column($props['groups'], 'kind'));
        self::assertSame([['Current bookings: Baden', true]], array_map(static fn (array $hit): array => [$hit['name'], $hit['named']], $props['groups'][0]['hits']));
        self::assertSame([['parish', $this->baden, 'Baden', ['BAD'], true]], array_map(static fn (array $hit): array => [$hit['type'], $hit['id'], $hit['name'], $hit['details'], $hit['named']], $props['groups'][1]['hits']));
        self::assertSame([['Adventskonzert', false]], array_map(static fn (array $hit): array => [$hit['name'], $hit['named']], $props['groups'][2]['hits']));
    }

    #[Requirement('FR-SRC-027')]
    #[Requirement('FR-SRC-025')]
    #[Requirement('FR-SRC-021')]
    public function test_bookings_are_ordered_by_match_and_then_by_closeness_to_today(): void
    {
        $result = $this->found(['q' => 'saal', 'kind' => 'bookings']);

        self::assertSame(self::SAAL, array_column($result['hits'], 'name'));
        self::assertSame([true, true, true, false, false, false, false], array_column($result['hits'], 'named'));
        self::assertSame([false, false, true, false, false, false, true], array_column($result['hits'], 'ended'));
        self::assertSame(['event', 'rental', 'event', 'event', 'event', 'blocked_period', 'event'], array_column($result['hits'], 'tag'));
        self::assertSame(['kind' => 'bookings', 'total' => 7, 'page' => 1, 'pages' => 1, 'size' => 25], array_intersect_key($result, array_flip(['kind', 'total', 'page', 'pages', 'size'])));
        $first = $result['hits'][0];
        self::assertSame('booking', $first['type']);
        // 12 December 2026, 10:00 in Zurich.
        self::assertSame((new DateTimeImmutable('2026-12-12 09:00:00 UTC'))->getTimestamp(), $first['start']);
        self::assertSame(['Kapelle', 'Anna Keller', 'St. Martin'], $first['details']);
    }

    #[Requirement('FR-SRC-025')]
    public function test_every_word_must_match_and_a_booking_is_found_by_the_persons_assigned_to_it(): void
    {
        // Anna Keller organizes every event; no title holds both words, so the date alone orders them.
        self::assertSame(['Chorprobe', 'Saalputz', 'Adventskonzert', 'Saal reinigen', 'Vesper im Herbst'], $this->names(['q' => 'Keller saal', 'kind' => 'bookings']));
        self::assertSame(['Chorprobe'], $this->names(['q' => 'chor keller', 'kind' => 'bookings']));
        self::assertSame(0, $this->found(['q' => 'keller orgel', 'kind' => 'bookings'])['total']);
    }

    #[Requirement('FR-SRC-027')]
    public function test_records_without_a_date_are_ordered_by_match_and_then_by_name(): void
    {
        $catalog = $this->app->make(ResourceCatalog::class);
        foreach ([['STM-2', 'Zimmer Kirchplatz'], ['STM-1', 'Kirchplatz Stube'], ['STM-KIRCHPLATZ', 'Archiv'], ['STM-3', 'Änderungsraum Kirchplatz']] as [$code, $name]) {
            self::assertIsInt($catalog->addRoom(new RoomDetails($this->building, $this->group, $code, $name)));
        }

        $result = $this->found(['q' => 'kirchplatz', 'kind' => 'resources']);

        // By name first, in the order of the language; then what is found by its site or its code.
        self::assertSame([
            ['Änderungsraum Kirchplatz', true],
            ['Kirchplatz Stube', true],
            ['Zimmer Kirchplatz', true],
            ['Archiv', false],
            ['Pfarreizentrum', false],
        ], array_map(static fn (array $hit): array => [$hit['name'], $hit['named']], $result['hits']));
        self::assertSame(['Kirchplatz 1'], $result['hits'][4]['details']);
        self::assertSame('building', $result['hits'][4]['type']);
        self::assertSame([], $result['facets']);
        self::assertNull($result['criteria']);
    }

    #[Requirement('FR-SRC-025')]
    public function test_a_saved_list_is_found_by_name_and_description_only_by_who_may_see_it(): void
    {
        $other = AccountFactory::new()->withTwoFactor()->create();
        $lists = $this->app->make(SavedLists::class);
        $mine = new ListReader($this->account, $this->app->make(People::class)->register('Me', 'Reader', null), false);
        $theirs = new ListReader($other->id, $other->person_id, false);
        $definition = new ListDefinition(BookingKind::cases());
        $shared = $lists->add($theirs, new ListDetails('Konzerte', 'Alle Orgelkonzerte', null, ListVisibility::AllUsers, $definition));
        $own = $lists->add($mine, new ListDetails('Orgelstunden', null, null, ListVisibility::Private, $definition));
        self::assertIsInt($shared);
        self::assertIsInt($own);
        self::assertIsInt($lists->add($theirs, new ListDetails('Orgel privat', null, null, ListVisibility::Private, $definition)));
        $archived = $lists->add($mine, new ListDetails('Orgel alt', null, null, ListVisibility::Private, $definition));
        self::assertIsInt($archived);
        self::assertNull($lists->setArchived($mine, $archived, true));

        $result = $this->found(['q' => 'orgel', 'kind' => 'lists']);

        self::assertSame([
            ['list', $own, 'Orgelstunden', [], true],
            ['list', $shared, 'Konzerte', ['Alle Orgelkonzerte'], false],
        ], array_map(static fn (array $hit): array => [$hit['type'], $hit['id'], $hit['name'], $hit['details'], $hit['named']], $result['hits']));
        // A built-in list is found by its name in the reader's language.
        self::assertContains('Everything current', $this->names(['q' => 'everything', 'kind' => 'lists']));
    }

    #[Requirement('FR-SRC-028')]
    public function test_the_booking_hits_offer_filters_with_the_number_of_hits_of_each_value(): void
    {
        $query = ['q' => 'saal', 'kind' => 'bookings'];

        self::assertSame(['fk', 'fw', 'fp', 'fr', 'fn'], array_column($this->found($query)['facets'], 'name'));
        self::assertSame(['event' => 5, 'blocked_period' => 1, 'rental' => 1], $this->offered($query, 'fk'));
        self::assertSame(['week' => 2, 'month' => 4, 'later' => 1, 'past' => 2], $this->offered($query, 'fw'));
        self::assertSame([(string) $this->martin => 4, (string) $this->baden => 2], $this->offered($query, 'fp'));
        self::assertSame([(string) $this->saal => 3, (string) $this->kapelle => 1], $this->offered($query, 'fr'));
        self::assertSame([(string) $this->anna => 5], $this->offered($query, 'fn'));
        $labels = [];
        foreach ($this->found($query)['facets'] as $facet) {
            $labels[$facet['name']] = array_column($facet['values'], 'label');
        }
        // A record is named as the reader sees it; a kind and a period are named by the page.
        self::assertSame(['fk' => [null, null, null], 'fw' => [null, null, null, null], 'fp' => ['St. Martin', 'Baden'], 'fr' => ['Saal', 'Kapelle'], 'fn' => ['Anna Keller']], $labels);
    }

    #[Requirement('FR-SRC-028')]
    public function test_chosen_filters_all_apply_and_each_filter_counts_among_what_the_others_leave(): void
    {
        $query = ['q' => 'saal', 'kind' => 'bookings'];

        self::assertSame(['Saalputz', 'Saal reinigen', 'Chorprobe', 'Adventskonzert', 'Vesper im Herbst'], $this->names([...$query, 'fk' => 'event']));
        self::assertSame(['Saalmiete'], $this->names([...$query, 'fk' => 'rental']));
        self::assertSame(['Saalputz', 'Chorprobe'], $this->names([...$query, 'fw' => 'week']));
        self::assertSame(['Saalputz', 'Chorprobe', 'Adventskonzert', 'Umbau'], $this->names([...$query, 'fw' => 'month']));
        self::assertSame(['Saalmiete'], $this->names([...$query, 'fw' => 'later']));
        self::assertSame(['Saal reinigen', 'Vesper im Herbst'], $this->names([...$query, 'fw' => 'past']));
        self::assertSame(['Adventskonzert', 'Vesper im Herbst'], $this->names([...$query, 'fp' => (string) $this->baden]));
        self::assertSame(['Saalmiete', 'Chorprobe', 'Umbau'], $this->names([...$query, 'fr' => (string) $this->saal]));
        self::assertSame(['Saalputz', 'Saal reinigen', 'Chorprobe', 'Adventskonzert', 'Vesper im Herbst'], $this->names([...$query, 'fn' => (string) $this->anna]));
        self::assertSame(['Chorprobe'], $this->names([...$query, 'fk' => 'event', 'fr' => (string) $this->saal, 'fw' => 'week', 'fp' => (string) $this->martin, 'fn' => (string) $this->anna]));

        $narrowed = [...$query, 'fk' => 'event', 'fp' => (string) $this->martin];
        self::assertSame(3, $this->found($narrowed)['total']);
        // The filter by kind counts among the bookings of St. Martin, the one by parish among the events.
        self::assertSame(['event' => 3, 'rental' => 1], $this->offered($narrowed, 'fk'));
        self::assertSame([(string) $this->martin => 3, (string) $this->baden => 2], $this->offered($narrowed, 'fp'));
        self::assertSame(['week' => 2, 'month' => 2, 'past' => 1], $this->offered($narrowed, 'fw'));
        self::assertSame([(string) $this->saal => 1, (string) $this->kapelle => 1], $this->offered($narrowed, 'fr'));
    }

    #[Requirement('FR-SRC-028')]
    public function test_a_filter_value_that_names_nothing_leaves_no_hit(): void
    {
        $query = ['q' => 'saal', 'kind' => 'bookings'];

        foreach ([['fk' => 'party'], ['fw' => 'someday'], ['fp' => '999999'], ['fr' => 'x1'], ['fn' => '0']] as $filter) {
            $result = $this->found([...$query, ...$filter]);

            self::assertSame(0, $result['total'], (string) json_encode($filter));
            self::assertSame([], $result['hits']);
            self::assertSame(1, $result['pages']);
        }
    }

    #[Requirement('FR-SRC-029')]
    #[Requirement('FR-SRC-027')]
    public function test_the_hits_of_a_kind_come_in_pages_of_25_cut_from_one_order(): void
    {
        $event = ['kind' => 'event', 'organizer' => $this->anna, 'status' => 'planned', 'parishes' => [$this->martin]];
        // Twelve to come and fourteen that have ended, all by title; one more to come by its topic.
        foreach (range(1, 12) as $day) {
            $this->post(route('bookings.store'), [...$event, 'title' => "Probe Zusatz {$day}", 'start' => sprintf('2027-03-%02dT10:00', $day), 'end' => sprintf('2027-03-%02dT11:00', $day)])->assertSessionHasNoErrors();
        }
        foreach (range(1, 14) as $day) {
            $this->post(route('bookings.store'), [...$event, 'title' => "Alt Zusatz {$day}", 'start' => sprintf('2026-09-%02dT10:00', $day), 'end' => sprintf('2026-09-%02dT11:00', $day)])->assertSessionHasNoErrors();
        }
        $this->post(route('bookings.store'), [...$event, 'title' => 'Sitzung', 'topic' => 'Zusatz', 'start' => '2026-12-15T10:00', 'end' => '2026-12-15T11:00'])->assertSessionHasNoErrors();
        $query = ['q' => 'zusatz', 'kind' => 'bookings'];

        $first = $this->found($query);
        self::assertSame(['total' => 27, 'page' => 1, 'pages' => 2, 'size' => 25], array_intersect_key($first, array_flip(['total', 'page', 'pages', 'size'])));
        self::assertSame([
            ...array_map(static fn (int $day): string => "Probe Zusatz {$day}", range(1, 12)),
            ...array_map(static fn (int $day): string => "Alt Zusatz {$day}", range(14, 2)),
        ], array_column($first['hits'], 'name'));

        $second = $this->found([...$query, 'page' => '2']);
        self::assertSame(['Alt Zusatz 1', 'Sitzung'], array_column($second['hits'], 'name'));
        self::assertSame([true, false], array_column($second['hits'], 'ended'));
        self::assertSame(2, $second['page']);
        // A page beyond the last shows the last (ADR-0082 item 8).
        self::assertSame(['Alt Zusatz 1', 'Sitzung'], $this->names([...$query, 'page' => '9']));
        self::assertSame(2, $this->found([...$query, 'page' => '9'])['page']);
        // The overview states the number and shows the first five (FR-SRC-029 criterion 2).
        $overview = $this->search(['q' => 'zusatz']);
        self::assertIsArray($overview['groups']);
        self::assertSame(27, $overview['groups'][0]['total']);
        self::assertCount(5, $overview['groups'][0]['hits']);
    }

    #[Requirement('FR-SRC-031')]
    public function test_the_booking_hits_are_carried_over_into_the_criteria_search(): void
    {
        $plain = $this->found(['q' => 'saal', 'kind' => 'bookings'])['criteria'];
        self::assertSame('/search/advanced?'.http_build_query(['kinds' => 'event,rental,blocked_period', 'c' => [['a' => 'full_text', 'o' => 'contains', 'l' => 'and', 'v' => ['saal']]]]), $plain);

        foreach ([
            [],
            ['fk' => 'event'],
            ['fw' => 'week'],
            ['fw' => 'month'],
            ['fw' => 'later'],
            ['fw' => 'past'],
            ['fp' => (string) $this->martin],
            ['fr' => (string) $this->saal],
            ['fn' => (string) $this->anna],
            ['fk' => 'event', 'fw' => 'month', 'fp' => (string) $this->martin, 'fn' => (string) $this->anna],
        ] as $filters) {
            $result = $this->found(['q' => 'saal', 'kind' => 'bookings', ...$filters]);
            self::assertIsString($result['criteria']);
            $titles = [];
            $this->get($result['criteria'].'&cols=title&size=200')->assertOk()->assertInertia(function (Assert $page) use (&$titles): void {
                $props = $page->component('search/Search')->toArray()['props'];
                self::assertSame([], $props['problems']);
                $titles = self::titlesOf($props['result']);
            });
            $names = array_column($result['hits'], 'name');
            sort($names);
            sort($titles);

            // The criteria search returns the same bookings (FR-SRC-031 criterion 2).
            self::assertSame($names, $titles, (string) json_encode($filters));
        }
    }

    #[Requirement('FR-SRC-030')]
    public function test_the_address_names_the_search_and_an_address_it_cannot_read_is_refused(): void
    {
        $props = $this->search(['q' => ' Saal ', 'kind' => 'bookings', 'page' => '3', 'fk' => 'event', 'fp' => (string) $this->martin]);
        self::assertSame(['q' => 'Saal', 'kind' => 'bookings', 'page' => 3, 'filters' => ['fk' => 'event', 'fp' => (string) $this->martin]], $props['search']);
        self::assertSame(1, $this->found(['q' => 'saal', 'kind' => 'bookings', 'page' => '0'])['page']);

        foreach ([
            ['tenant' => 'x'],
            ['q' => ['saal']],
            ['q' => str_repeat('ü', 201)],
            ['q' => 'saal', 'kind' => 'posts'],
            ['q' => 'saal', 'kind' => ['bookings']],
            ['q' => 'saal', 'kind' => 'bookings', 'page' => 'x'],
            ['q' => 'saal', 'kind' => 'bookings', 'page' => '-1'],
            ['q' => 'saal', 'kind' => 'bookings', 'page' => '1234567890'],
            ['q' => 'saal', 'kind' => 'bookings', 'fk' => 'Event!'],
            ['q' => 'saal', 'kind' => 'bookings', 'fp' => str_repeat('1', 41)],
            ['q' => 'saal', 'kind' => 'bookings', 'fr' => ['1']],
            // Filters belong to the hits of one kind.
            ['q' => 'saal', 'fk' => 'event'],
        ] as $query) {
            $this->get(route('search.index', $query))->assertStatus(400);
        }
        $this->get(route('search.index', ['q' => str_repeat('ü', 200), 'kind' => 'bookings', 'page' => '123456789', 'fp' => str_repeat('1', 40)]))->assertOk();
    }

    #[Requirement('FR-SRC-018')]
    public function test_an_address_of_the_criteria_search_from_before_keeps_working(): void
    {
        $rows = [['a' => 'title', 'o' => 'is_not_empty']];

        $this->get(route('search.index', ['c' => $rows, 'q' => 'saal', 'size' => '25']))->assertRedirect(route('search.advanced', ['c' => $rows, 'q' => 'saal', 'size' => '25']));
        $this->get(route('search.index', ['kinds' => 'event']))->assertRedirect(route('search.advanced', ['kinds' => 'event']));
    }
}
