<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\Lists\ListCells;
use App\Adapters\Http\Lists\ListColours;
use App\Adapters\Http\Lists\ListPresentation;
use App\Adapters\Http\Lists\ListResults;
use App\Adapters\Http\Lists\ListsController;
use App\Adapters\Http\Lists\ListValues;
use App\Adapters\Http\Lists\MainListController;
use App\Adapters\Http\Lists\SearchController;
use App\Adapters\Http\Lists\ViewState;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ColourAssignments;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\ResultCells;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The result view of a search and of a saved list (ADR-0080): columns, order, narrowing and paging
 * as the address names them, and the columns and the order a list is saved with.
 */
#[CoversClass(ListResults::class)]
#[CoversClass(ListCells::class)]
#[CoversClass(ListColours::class)]
#[CoversClass(ListValues::class)]
#[CoversClass(ListPresentation::class)]
#[CoversClass(ViewState::class)]
#[CoversClass(SearchController::class)]
#[CoversClass(ListsController::class)]
#[CoversClass(MainListController::class)]
final class ResultViewTest extends TestCase
{
    use CatalogIds;
    use ResultCells;
    use TenantDatabases;

    private const array ANY = ['a' => 'title', 'o' => 'is_not_empty'];

    private Authenticatable $reader;

    private int $martin;

    private int $baden;

    private int $anna;

    private int $beat;

    protected function setUp(): void
    {
        parent::setUp();
        // It is 10 December 2026.
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $parishes = $this->app->make(Parishes::class);
        $martin = $parishes->add('St. Martin', 'STM');
        $baden = $parishes->add('Baden', 'BAD');
        self::assertIsInt($martin);
        self::assertIsInt($baden);
        [$this->martin, $this->baden] = [$martin, $baden];
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);

        $this->reader = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($this->id($this->reader), [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::MaintainResources)]);
        $this->actingAs($this->reader);
        $people = $this->app->make(People::class);
        $this->anna = $people->register('Anna', 'Muster', null);
        $this->beat = $people->register('Beat', 'Beispiel', null);
        $catalogs = $this->app->make(BookingCatalogs::class);
        $roles = $catalogs->entries(CatalogKind::Role);
        $event = ['kind' => 'event', 'organizer' => $this->anna, 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'status' => 'planned'];
        foreach ([
            [
                ...$event, 'title' => 'Adventskonzert', 'short_title' => 'Konzert', 'topic' => 'Bach', 'description' => 'Chor und Orgel', 'internal_remarks' => 'Schlüssel beim Sakristan',
                'parishes' => [$martin], 'rooms' => [$saal], 'contributors' => [$this->beat], 'publish_notice_board' => true,
                'roles' => [['role' => $roles[0]->id, 'person' => $this->beat], ['role' => $roles[1]->id]],
                'services' => [['service' => $catalogs->entries(CatalogKind::Service)[0]->id, 'person' => $this->anna]],
            ],
            [...$event, 'title' => 'Vesper', 'status' => 'confirmed', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00', 'parishes' => [$baden]],
            ['kind' => 'rental', 'title' => 'Geburtstag', 'start' => '2026-12-22T10:00', 'duration' => 240, 'rental_status' => $this->catalogId(RentalStatus::Requested), 'external_party_name' => 'Familie Huber', 'parishes' => [$martin], 'rooms' => [$saal]],
            ['kind' => 'blocked_period', 'title' => 'Umbau', 'start' => '2027-01-04T00:00', 'end' => '2027-01-10T00:00', 'block_reason' => $this->catalogId(BlockReason::Renovation), 'rooms' => [$saal]],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
        // A booking that has ended, and one that was cancelled.
        DB::table('bookings')->insert(['kind' => 'event', 'title' => 'Erntedank', 'starts_at' => '2026-11-01 09:00:00', 'ends_at' => '2026-11-01 10:00:00', 'status' => 'cancelled', 'created_by' => $this->id($this->reader), 'created_at' => '2026-10-01 08:00:00', 'last_changed_by' => $this->id($this->reader), 'last_changed_at' => '2026-10-01 08:00:00']);
    }

    private function id(Authenticatable $account): int
    {
        $id = $account->getAuthIdentifier();
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed> the properties of the search page
     */
    private function search(array $query = []): array
    {
        return $this->props(route('search.advanced', ['c' => [self::ANY], ...$query]));
    }

    /** @return array<string, mixed> the properties of a page */
    private function props(string $uri): array
    {
        $props = [];
        $this->get($uri)->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed> the result of a search
     */
    private function found(array $query = []): array
    {
        $result = $this->search($query)['result'];
        self::assertIsArray($result);

        /** @var array<string, mixed> $result */
        return $result;
    }

    /** @param  array<string, mixed>  $more */
    private function saved(string $name, array $more = []): int
    {
        $response = $this->post(route('lists.store'), ['name' => $name, 'visibility' => 'all_users', 'kinds' => ['event', 'rental', 'blocked_period'], 'rows' => [], ...$more])->assertSessionHasNoErrors();

        return (int) basename((string) $response->headers->get('Location'));
    }

    #[Requirement('FR-LST-043')]
    #[Requirement('FR-LST-062')]
    #[Requirement('FR-SRC-011')]
    public function test_a_search_is_ordered_by_what_its_address_names(): void
    {
        // By start, as long as the address names no order.
        $plain = $this->found();
        self::assertSame(['Erntedank', 'Adventskonzert', 'Vesper', 'Geburtstag', 'Umbau'], self::titlesOf($plain));
        self::assertSame([['attribute' => 'start', 'descending' => false]], $plain['sort']);
        self::assertSame($plain['sort'], $plain['stored']);
        self::assertFalse($plain['fallback']);

        self::assertSame(['Vesper', 'Umbau', 'Geburtstag', 'Erntedank', 'Adventskonzert'], self::titlesOf($this->found(['sort' => '-title'])));
        // A fixed set in its declared order, a booking without a value last, then by start.
        self::assertSame(['Adventskonzert', 'Vesper', 'Erntedank', 'Geburtstag', 'Umbau'], self::titlesOf($this->found(['sort' => 'status'])));
        self::assertSame(['Vesper', 'Adventskonzert', 'Erntedank', 'Geburtstag', 'Umbau'], self::titlesOf($this->found(['sort' => 'booking_kind,-start'])));
        // Records by their names: Baden before St. Martin, and no parish last in both directions.
        self::assertSame(['Vesper', 'Adventskonzert', 'Geburtstag', 'Erntedank', 'Umbau'], self::titlesOf($this->found(['sort' => 'parishes'])));
        self::assertSame(['Adventskonzert', 'Geburtstag', 'Vesper', 'Erntedank', 'Umbau'], self::titlesOf($this->found(['sort' => '-parishes'])));
        // The creator is a person by name.
        self::assertSame(5, $this->found(['sort' => 'created_by'])['total']);

        $sorted = $this->search(['sort' => '-parishes,title']);
        self::assertIsArray($sorted['view']);
        self::assertSame('-parishes,title', $sorted['view']['sort']);
        self::assertIsArray($sorted['result']);
        self::assertSame([['attribute' => 'parishes', 'descending' => true], ['attribute' => 'title', 'descending' => false]], $sorted['result']['sort']);
        self::assertSame([['attribute' => 'start', 'descending' => false]], $sorted['result']['stored']);
    }

    #[Requirement('FR-LST-016')]
    #[Requirement('FR-LST-043')]
    public function test_an_order_the_result_does_not_offer_falls_back_to_the_stored_one_and_says_so(): void
    {
        $catalog = $this->app->make(CriteriaCatalog::class);
        $topic = $catalog->meaning('topic');
        self::assertNotNull($topic);
        $catalog->setActive($topic->id, false);

        foreach (['involved_persons', 'role_assignment', 'weekday_of_start', 'full_text', 'shoe_size', 'topic', 'title,title', 'title,start,end,status', '-title,shoe_size'] as $sort) {
            $result = $this->found(['sort' => $sort]);
            self::assertTrue($result['fallback'], $sort);
            self::assertSame([['attribute' => 'start', 'descending' => false]], $result['sort'], $sort);
            self::assertSame(['Erntedank', 'Adventskonzert', 'Vesper', 'Geburtstag', 'Umbau'], self::titlesOf($result), $sort);
        }
        // The columns say which of them sort.
        $columns = $this->found(['cols' => 'title,involved_persons,rooms'])['columns'];
        self::assertIsArray($columns);
        self::assertSame([true, false, true], array_column($columns, 'sortable'));
    }

    #[Requirement('FR-LST-012')]
    #[Requirement('FR-LST-042')]
    #[Requirement('FR-LST-051')]
    public function test_the_columns_show_what_the_booking_holds(): void
    {
        $people = $this->app->make(People::class);
        [$anna, $beat] = [(string) $people->displayName($this->anna), (string) $people->displayName($this->beat)];
        $me = (string) $people->displayName(DB::table('accounts')->where('id', $this->id($this->reader))->value('person_id'));
        $catalogs = $this->app->make(BookingCatalogs::class);
        $names = $this->app->make(CatalogNames::class);
        $roles = array_map($names->of(...), array_slice($catalogs->entries(CatalogKind::Role), 0, 2));
        $service = $names->of($catalogs->entries(CatalogKind::Service)[0]);
        $shown = function (string $cols, string $title): array {
            $result = $this->found(['cols' => $cols]);
            $position = array_search($title, self::titlesOf($this->found(['cols' => 'title'])), true);
            self::assertIsInt($position);
            $cells = [];
            foreach (explode(',', $cols) as $attribute) {
                $cells[$attribute] = self::column($result, $attribute)[$position];
            }
            self::assertSame(explode(',', $cols), array_column(is_array($result['columns']) ? $result['columns'] : [], 'attribute'));
            self::assertSame([], $result['omitted']);

            return $cells;
        };
        $first = 'end,duration,weekday_of_start,booking_kind,status,short_title,topic,description,internal_remarks,organizer,internal_contact_only,contributors,involved_persons,assigned_role,role_assignment,service_kind,service_responsible';
        $second = 'parishes,buildings,rooms,room_groups,room_approval_state,equipment,equipment_approval_state,rental_status,renter,blocked_reason,notice_board,local_press,publication_areas,series,created_by,created_at,last_changed_by,last_changed_at,start';

        $concert = [...$shown($first, 'Adventskonzert'), ...$shown($second, 'Adventskonzert')];
        self::assertSame([
            'end' => (new DateTimeImmutable('2026-12-20 19:30', new \DateTimeZone('Europe/Zurich')))->getTimestamp(),
            'duration' => '2:30',
            'weekday_of_start' => 'Sunday',
            'booking_kind' => __('bookings.kind.event'),
            'status' => '',
            'short_title' => 'Konzert',
            'topic' => 'Bach',
            'description' => 'Chor und Orgel',
            'internal_remarks' => 'Schlüssel beim Sakristan',
            'organizer' => $anna,
            'internal_contact_only' => __('common.no'),
            'contributors' => $beat,
            'involved_persons' => "{$anna}, {$beat}",
            'assigned_role' => implode(', ', $roles),
            'role_assignment' => "{$roles[0]}: {$beat}, {$roles[1]}: ".__('lists.cell.open'),
            'service_kind' => $service,
            'service_responsible' => $anna,
            'parishes' => 'St. Martin',
            'buildings' => 'Pfarreizentrum',
            'rooms' => 'STM-SAAL',
            'room_groups' => 'Zentrum',
            'room_approval_state' => 'not_required',
            'equipment' => '',
            'equipment_approval_state' => 'not_required',
            'rental_status' => '',
            'renter' => '',
            'blocked_reason' => '',
            'notice_board' => __('common.yes'),
            'local_press' => __('common.no'),
            'publication_areas' => '',
            'series' => '',
            'created_by' => $me,
            'created_at' => 1_796_893_200,
            'last_changed_by' => $me,
            'last_changed_at' => 1_796_893_200,
            'start' => (new DateTimeImmutable('2026-12-20 17:00', new \DateTimeZone('Europe/Zurich')))->getTimestamp(),
        ], $concert);

        // What only an event has stays empty for another kind.
        $block = [...$shown($first, 'Umbau'), ...$shown($second, 'Umbau')];
        self::assertSame(['', '', '', '', '', ''], [$block['duration'], $block['status'], $block['internal_contact_only'], $block['notice_board'], $block['room_approval_state'], $block['organizer']]);
        self::assertSame(__('catalogs.default.block_reason.renovation'), $block['blocked_reason']);
        self::assertSame(__('bookings.kind.blocked_period'), $block['booking_kind']);
        self::assertSame('Monday', $block['weekday_of_start']);

        // The kinds of cell the page draws.
        $result = $this->found(['cols' => 'start,title,status,rental_status,room_approval_state,topic']);
        self::assertIsArray($result['bookings']);
        $kinds = static fn (int $row): array => array_column($result['bookings'][$row]['cells'], 't');
        self::assertSame(['instant', 'title', 'state', 'text', 'approval', 'text'], $kinds(1));
        self::assertSame(['instant', 'title', 'text', 'state', 'approval', 'text'], $kinds(3));
        self::assertSame(['instant', 'title', 'text', 'text', 'text', 'text'], $kinds(4));
        self::assertSame(['narrow', 'wide', 'medium'], [$result['columns'][2]['width'], $result['columns'][1]['width'], $result['columns'][0]['width']]);
        // A booking that ended is past, a cancelled one cancelled (FR-LST-057).
        self::assertSame([[true, true], [false, false]], [[$result['bookings'][0]['past'], $result['bookings'][0]['cancelled']], [$result['bookings'][1]['past'], $result['bookings'][1]['cancelled']]]);
        self::assertSame(['key' => 'requested', 'name' => __('catalogs.default.rental_status.requested')], $result['bookings'][3]['rentalStatus']);
    }

    #[Requirement('FR-LST-051')]
    public function test_a_cell_shows_what_the_booking_page_shows_the_reader_and_nothing_more(): void
    {
        DB::table('bookings')->where('title', 'Adventskonzert')->update(['contact_internal_only' => true]);
        $cols = ['cols' => 'title,internal_remarks,organizer,involved_persons'];
        $people = $this->app->make(People::class);

        $own = $this->found($cols);
        self::assertSame('Schlüssel beim Sakristan', self::column($own, 'internal_remarks')[1]);
        self::assertSame($people->displayName($this->anna), self::column($own, 'organizer')[1]);

        // Somebody who may not edit the booking reads neither the remarks nor the internal contact.
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());
        $other = $this->found($cols);
        self::assertSame('', self::column($other, 'internal_remarks')[1]);
        self::assertSame('', self::column($other, 'organizer')[1]);
        // She still answers for a service, which the booking page shows to everybody.
        self::assertSame($people->displayName($this->beat).', '.$people->displayName($this->anna), self::column($other, 'involved_persons')[1]);
        // A contact that is not internal is shown to everybody.
        self::assertSame($people->displayName($this->anna), self::column($other, 'organizer')[2]);
    }

    #[Requirement('FR-LST-060')]
    #[Requirement('FR-DIR-021')]
    public function test_a_person_in_a_row_leads_to_their_card(): void
    {
        $people = $this->app->make(People::class);
        $result = $this->found(['cols' => 'title,organizer,involved_persons']);
        self::assertIsArray($result['bookings']);
        $cells = $result['bookings'][1]['cells'];

        self::assertSame(['t' => 'text', 'v' => (string) $people->displayName($this->anna), 'people' => [['id' => $this->anna, 'name' => (string) $people->displayName($this->anna)]]], $cells[1]);
        self::assertSame([$this->anna, $this->beat], array_column($cells[2]['people'], 'id'));
        // A person the reader may not see in the cell is not offered as a link either.
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());
        DB::table('bookings')->where('title', 'Adventskonzert')->update(['contact_internal_only' => true]);
        self::assertSame([], $this->found(['cols' => 'title,organizer'])['bookings'][1]['cells'][1]['people']);
    }

    #[Requirement('FR-LST-042')]
    #[Requirement('FR-LST-013')]
    public function test_a_column_that_is_not_offered_is_left_out_and_named(): void
    {
        $catalog = $this->app->make(CriteriaCatalog::class);
        $topic = $catalog->meaning('topic');
        self::assertNotNull($topic);
        $catalog->setActive($topic->id, false);

        $result = $this->found(['cols' => 'title,topic,full_text,shoe_size,rooms']);
        self::assertIsArray($result['columns']);
        self::assertSame(['title', 'rooms'], array_column($result['columns'], 'attribute'));
        self::assertSame([__('criteria.attribute.topic'), __('criteria.attribute.full_text'), 'shoe_size'], $result['omitted']);
        self::assertCount(2, is_array($result['bookings']) && is_array($result['bookings'][0]) ? $result['bookings'][0]['cells'] : []);

        // More columns than a list may have are no address of a result.
        $this->get(route('search.advanced', ['c' => [self::ANY], 'cols' => implode(',', array_fill(0, 21, 'title'))]))->assertStatus(400);
        self::assertCount(20, $this->found(['cols' => implode(',', array_fill(0, 20, 'title'))])['columns']);
    }

    #[Requirement('FR-LST-046')]
    #[Requirement('FR-LST-047')]
    #[Requirement('FR-LST-048')]
    #[Requirement('FR-LST-049')]
    public function test_the_view_narrows_a_search_and_the_count_follows(): void
    {
        $titles = function (array $query): array {
            $result = $this->found($query);
            self::assertSame(count(self::titlesOf($result)), $result['total']);

            return self::titlesOf($result);
        };

        // The address of a search is the whole question: past bookings are part of it.
        self::assertSame(['Erntedank', 'Adventskonzert', 'Vesper', 'Geburtstag', 'Umbau'], $titles([]));
        self::assertSame(['Adventskonzert', 'Vesper', 'Geburtstag', 'Umbau'], $titles(['past' => '0']));
        self::assertSame(['Adventskonzert'], $titles(['q' => ' orgel  bach ']));
        self::assertSame(['Vesper'], $titles(['parish' => (string) $this->baden]));
        self::assertSame(['Vesper', 'Geburtstag'], $titles(['from' => '2026-12-21', 'until' => '2026-12-22']));
        self::assertSame(['Geburtstag', 'Umbau'], $titles(['from' => '2026-12-22']));
        self::assertSame(['Erntedank', 'Adventskonzert'], $titles(['until' => '2026-12-20']));
        self::assertSame(['Geburtstag'], $titles(['parish' => (string) $this->martin, 'from' => '2026-12-21', 'past' => '0', 'q' => 'Geb', 'sort' => '-title']));
        self::assertSame([], $titles(['q' => 'nirgends']));
        // A text without a word narrows nothing.
        self::assertCount(5, $titles(['q' => ' - ']));

        $props = $this->search(['q' => ' Orgel ', 'parish' => (string) $this->martin, 'from' => '2026-12-01', 'until' => '2026-12-31', 'past' => '0', 'size' => '25', 'page' => '3']);
        self::assertSame(['sort' => '', 'page' => 3, 'size' => 25, 'past' => false, 'pastDefault' => true, 'q' => 'Orgel', 'parish' => $this->martin, 'from' => '2026-12-01', 'until' => '2026-12-31', 'cols' => '', 'sep' => '', 'stat' => '', 'colour' => '', 'sizes' => [25, 50, 100, 200], 'limited' => false], $props['view']);
        self::assertIsArray($props['result']);
        // A page beyond the last shows the last.
        self::assertSame([1, 1, 1, 1], [$props['result']['total'], $props['result']['page'], $props['result']['first'], $props['result']['last']]);
        self::assertSame([['value' => $this->baden, 'label' => 'Baden'], ['value' => $this->martin, 'label' => 'St. Martin']], collect($props['result']['parishes'])->sortBy('label')->values()->all());
        self::assertSame([0, 0], [$this->found(['q' => 'nirgends'])['first'], $this->found(['q' => 'nirgends'])['last']]);
    }

    #[Requirement('NFR-PERF-012')]
    public function test_a_result_is_paged_by_fifty_up_to_two_hundred_with_its_total(): void
    {
        // Fifty rows by default, every page with the total.
        $plain = $this->search();
        self::assertIsArray($plain['view']);
        self::assertSame([50, false], [$plain['view']['size'], $plain['view']['limited']]);
        self::assertSame(5, $this->found()['total']);
        // More than the largest page is read as the largest, and the page says so.
        $more = $this->search(['size' => '500']);
        self::assertIsArray($more['view']);
        self::assertSame([200, true], [$more['view']['size'], $more['view']['limited']]);
        self::assertIsArray($more['result']);
        self::assertSame(5, $more['result']['total']);
        $id = $this->saved('Everything');
        $this->get(route('lists.show', ['list' => $id, 'size' => '1000']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('view.size', 200)
            ->where('view.limited', true));
    }

    #[Requirement('FR-LST-062')]
    #[Requirement('FR-SRC-018')]
    public function test_an_address_the_view_cannot_read_is_refused(): void
    {
        foreach ([
            ['sort' => 'Title'], ['sort' => 'title;drop'], ['sort' => ['title']], ['sort' => str_repeat('a,', 20).'a'], ['cols' => '-title'], ['cols' => 'title,'],
            ['page' => 'x'], ['page' => '-1'], ['page' => '12345678901'], ['size' => '7'], ['size' => '50x'], ['past' => '2'], ['past' => 'yes'],
            ['q' => str_repeat('a', 201)], ['parish' => 'x'], ['parish' => '1.5'], ['from' => 'soon'], ['from' => '2026-02-30'], ['until' => '2026-12-1'], ['until' => ['2026-12-01']],
        ] as $query) {
            $this->get(route('search.advanced', ['c' => [self::ANY], ...$query]))->assertStatus(400);
        }
        $this->get(route('search.advanced', ['c' => [self::ANY], 'q' => str_repeat('ü', 200), 'page' => '0', 'past' => '1', 'size' => '200']))->assertOk();

        // A saved list knows the view and nothing of a search.
        $id = $this->saved('Everything');
        foreach ([['cols' => 'title'], ['kinds' => 'event'], ['c' => [self::ANY]], ['tenant' => 'x'], ['size' => '7'], ['from' => 'soon']] as $query) {
            $this->get(route('lists.show', ['list' => $id, ...$query]))->assertStatus(400);
        }
        $this->get(route('lists.show', ['list' => $id, 'sort' => '-title', 'past' => '1', 'q' => 'a', 'parish' => '1', 'from' => '2026-01-01', 'until' => '2027-01-01', 'page' => '2', 'size' => '25']))->assertOk();
    }

    #[Requirement('FR-LST-012')]
    #[Requirement('FR-LST-014')]
    #[Requirement('FR-LST-046')]
    public function test_a_list_is_saved_with_its_columns_and_order_and_leaves_out_what_has_ended(): void
    {
        $id = $this->saved('By title', [
            'columns' => [['a' => 'title', 'label' => ' Anlass ', 'width' => 'wide'], ['a' => 'parishes', 'label' => '', 'width' => ''], ['a' => 'title']],
            'sort' => [['a' => 'parishes', 'd' => 'desc'], ['a' => 'title', 'd' => 'asc']],
        ]);

        $shown = $this->props(route('lists.show', ['list' => $id]));
        self::assertIsArray($shown['result']);
        self::assertSame([
            ['attribute' => 'title', 'label' => 'Anlass', 'width' => 'wide', 'sortable' => true, 'counted' => true],
            ['attribute' => 'parishes', 'label' => __('criteria.attribute.parishes'), 'width' => 'medium', 'sortable' => true, 'counted' => true],
            ['attribute' => 'title', 'label' => __('criteria.attribute.title'), 'width' => 'wide', 'sortable' => true, 'counted' => true],
        ], $shown['result']['columns']);
        // What ended before today is left out until the reader asks for it.
        self::assertSame(['Adventskonzert', 'Geburtstag', 'Vesper', 'Umbau'], self::titlesOf($shown['result']));
        self::assertSame([['attribute' => 'parishes', 'descending' => true], ['attribute' => 'title', 'descending' => false]], $shown['result']['stored']);
        self::assertIsArray($shown['view']);
        self::assertSame([false, false], [$shown['view']['past'], $shown['view']['pastDefault']]);
        $past = $this->props(route('lists.show', ['list' => $id, 'past' => '1', 'sort' => 'title']));
        self::assertSame(['Adventskonzert', 'Erntedank', 'Geburtstag', 'Umbau', 'Vesper'], self::titlesOf($past['result']));
        self::assertIsArray($past['result']);
        self::assertSame($shown['result']['stored'], $past['result']['stored']);
        self::assertSame([['attribute' => 'title', 'descending' => false]], $past['result']['sort']);

        // The catalogue counts what opening the list shows.
        $counts = [];
        $groups = $this->props(route('lists.index'))['groups'];
        self::assertIsArray($groups);
        foreach ($groups as $group) {
            foreach ($group['lists'] as $list) {
                $counts[$list['name']] = $list['count'];
            }
        }
        self::assertSame(4, $counts['By title']);

        // The editor shows them again, and a change of them is saved.
        $this->get(route('lists.edit', ['list' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.columns', [['a' => 'title', 'label' => 'Anlass', 'width' => 'wide'], ['a' => 'parishes', 'label' => '', 'width' => ''], ['a' => 'title', 'label' => '', 'width' => '']])
            ->where('list.sort', [['a' => 'parishes', 'd' => 'desc'], ['a' => 'title', 'd' => 'asc']])
            ->where('columns', fn ($columns): bool => collect($columns)->pluck('name')->contains('involved_persons') && ! collect($columns)->pluck('name')->contains('full_text')));
        $this->put(route('lists.update', ['list' => $id]), ['name' => 'By title', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [], 'columns' => [['a' => 'start']], 'sort' => [['a' => 'start', 'd' => 'desc']]])->assertSessionHasNoErrors();
        $changed = $this->props(route('lists.show', ['list' => $id]));
        self::assertIsArray($changed['result']);
        self::assertSame(['start'], array_column($changed['result']['columns'], 'attribute'));
        self::assertSame([['attribute' => 'start', 'descending' => true]], $changed['result']['sort']);
        self::assertSame(2, $changed['result']['total']);
        // A form that sends neither keeps the default ones.
        $plain = $this->props(route('lists.show', ['list' => $this->saved('Plain')]));
        self::assertIsArray($plain['result']);
        self::assertSame(['start', 'title', 'booking_kind', 'status', 'rooms', 'parishes'], array_column($plain['result']['columns'], 'attribute'));
    }

    #[Requirement('FR-LST-013')]
    #[Requirement('FR-LST-016')]
    public function test_saving_refuses_columns_and_an_order_that_do_not_hold_and_names_the_field(): void
    {
        $save = fn (array $more) => $this->post(route('lists.store'), ['name' => 'Odd', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [], 'columns' => [['a' => 'title']], 'sort' => [['a' => 'start', 'd' => 'asc']], ...$more]);
        $catalog = $this->app->make(CriteriaCatalog::class);
        $topic = $catalog->meaning('topic');
        self::assertNotNull($topic);
        $catalog->setActive($topic->id, false);

        $save(['columns' => []])->assertSessionHasErrors(['definition' => __('lists.problem.definition'), 'columns' => __('search.fault.no_column')]);
        $save(['columns' => array_fill(0, 21, ['a' => 'title'])])->assertSessionHasErrors(['columns' => __('search.fault.too_many_columns')]);
        $save(['columns' => [['a' => 'topic']]])->assertSessionHasErrors(['columns' => __('search.fault.unknown_column')]);
        $save(['columns' => [['a' => 'full_text']]])->assertSessionHasErrors(['columns' => __('search.fault.unknown_column')]);
        $save(['columns' => ['title']])->assertSessionHasErrors(['columns' => __('search.fault.unknown_column')]);
        $save(['columns' => [['a' => 'title', 'label' => str_repeat('a', 61)]]])->assertSessionHasErrors(['columns' => __('search.fault.column_label')]);
        $save(['columns' => [['a' => 'title', 'width' => 'huge']]])->assertSessionHasErrors(['columns' => __('search.fault.column_width')]);
        $save(['sort' => []])->assertSessionHasErrors(['sort' => __('search.fault.no_sort')]);
        $save(['sort' => array_fill(0, 4, ['a' => 'title', 'd' => 'asc'])])->assertSessionHasErrors('sort');
        $save(['sort' => [['a' => 'involved_persons', 'd' => 'asc']]])->assertSessionHasErrors(['sort' => __('search.fault.unknown_sort')]);
        $save(['sort' => [['a' => 'title'], ['a' => 'title', 'd' => 'desc']]])->assertSessionHasErrors(['sort' => __('search.fault.unknown_sort')]);
        // A direction that is not "desc" is ascending.
        $save(['sort' => [['a' => 'title', 'd' => 'up']]])->assertSessionHasNoErrors();
    }

    #[Requirement('FR-SRC-009')]
    #[Requirement('FR-LST-012')]
    public function test_a_search_hands_its_columns_and_its_order_to_a_new_list(): void
    {
        $catalog = $this->app->make(CriteriaCatalog::class);
        $status = $catalog->meaning('status');
        self::assertNotNull($status);
        $catalog->setActive($status->id, false);

        $this->get(route('lists.create', ['c' => [self::ANY], 'cols' => 'title,rooms', 'sort' => '-rooms,start']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.columns', [['a' => 'title', 'label' => '', 'width' => ''], ['a' => 'rooms', 'label' => '', 'width' => '']])
            ->where('list.sort', [['a' => 'rooms', 'd' => 'desc'], ['a' => 'start', 'd' => 'asc']]));
        // A new list starts with the default columns the tenant offers, by start.
        $this->get(route('lists.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.columns', fn ($columns): bool => collect($columns)->pluck('a')->all() === ['start', 'title', 'booking_kind', 'rooms', 'parishes'])
            ->where('list.sort', [['a' => 'start', 'd' => 'asc']])
            ->where('columns', fn ($columns): bool => ! collect($columns)->pluck('name')->contains('status')));
        $this->get(route('lists.create', ['size' => '7']))->assertStatus(400);
    }

    #[Requirement('FR-LST-022')]
    #[Requirement('NFR-SEC-026')]
    public function test_the_booking_list_shows_the_main_list_or_everything_current_and_says_which(): void
    {
        $current = $this->props(route('bookings.index'));
        self::assertIsArray($current['list']);
        self::assertSame([__('lists.builtin.everything_current'), false], [$current['list']['name'], $current['list']['chosen']]);
        self::assertSame(['Adventskonzert', 'Vesper', 'Geburtstag', 'Umbau'], self::titlesOf($current['result']));
        self::assertTrue($current['mayCreate']);

        $vesper = $this->saved('Vesper', ['rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['Vesper']]], 'colour' => 'status']);
        $this->post(route('lists.mark', ['list' => $vesper]), ['main' => true])->assertSessionHasNoErrors();

        $main = $this->props(route('bookings.index'));
        self::assertSame(['id' => $vesper, 'name' => 'Vesper', 'chosen' => true], $main['list']);
        self::assertSame(['Vesper'], self::titlesOf($main['result']));
        self::assertIsArray($main['result']);
        self::assertSame(['status', 'status'], [$main['result']['storedColour'], $main['result']['colour']['attribute'] ?? null]);
        // The view of the result is read from the address as on the page of the list.
        $viewed = $this->props(route('bookings.index', ['colour' => 'booking_kind', 'size' => '25', 'q' => 'nirgends']));
        self::assertIsArray($viewed['view']);
        self::assertSame(['booking_kind', 25, 'nirgends'], [$viewed['view']['colour'], $viewed['view']['size'], $viewed['view']['q']]);
        self::assertSame([], self::titlesOf($viewed['result']));
        // The address names no columns of its own and nothing but the view.
        foreach ([['cols' => 'title'], ['c' => [self::ANY]], ['status' => 'planned'], ['size' => '7']] as $query) {
            $this->get(route('bookings.index', $query))->assertStatus(400);
        }

        // A reader who chose none of their own sees everything current again.
        $this->post(route('lists.mark', ['list' => $vesper]), ['main' => false]);
        self::assertSame(false, $this->props(route('bookings.index'))['list']['chosen'] ?? null);
    }

    #[Requirement('FR-LST-063')]
    public function test_a_reader_shows_a_list_in_columns_of_their_own_and_takes_them_back(): void
    {
        $list = $this->saved('Advent', ['columns' => [['a' => 'title', 'label' => 'Anlass', 'width' => 'narrow'], ['a' => 'status']]]);
        $shown = function (string $route = 'lists.show') use ($list): array {
            $result = $this->props(route($route, $route === 'lists.show' ? ['list' => $list] : []))['result'];
            self::assertIsArray($result);

            return [array_column($result['columns'], 'attribute'), $result['personal']];
        };
        self::assertSame([['title', 'status'], false], $shown());
        $offered = $this->props(route('lists.show', ['list' => $list]))['result']['choosable'] ?? [];
        self::assertContains(['name' => 'rooms', 'label' => __('criteria.attribute.rooms')], $offered);
        self::assertNotContains('full_text', array_column($offered, 'name'));

        $this->from(route('lists.show', ['list' => $list]))->put(route('lists.columns', ['list' => $list]), ['columns' => ['rooms', 'title', 'internal_remarks']])
            ->assertSessionHasNoErrors()->assertRedirect(route('lists.show', ['list' => $list]));

        self::assertSame([['rooms', 'title', 'internal_remarks'], true], $shown());
        $result = $this->props(route('lists.show', ['list' => $list]))['result'];
        // A column of the list keeps its heading and its width; the stored list is unchanged.
        self::assertSame(['Anlass', 'narrow'], [$result['columns'][1]['label'], $result['columns'][1]['width']]);
        $this->get(route('lists.edit', ['list' => $list]))->assertInertia(fn (Assert $page) => $page->where('list.columns.0.a', 'title')->has('list.columns', 2));
        // The booking list shows the main list in the same columns.
        $this->post(route('lists.mark', ['list' => $list]), ['main' => true]);
        self::assertSame([['rooms', 'title', 'internal_remarks'], true], $shown('bookings.index'));
        // Another reader sees the list's own, and a cell they may not read stays empty in their choice.
        $other = AccountFactory::new()->withTwoFactor()->create();
        $this->actingAs($other);
        self::assertSame([['title', 'status'], false], $shown());
        $this->put(route('lists.columns', ['list' => $list]), ['columns' => ['title', 'internal_remarks']])->assertSessionHasNoErrors();
        self::assertSame(['', '', '', ''], array_map(strval(...), self::column($this->props(route('lists.show', ['list' => $list]))['result'], 'internal_remarks')));

        // What cannot be kept is refused; a list that is not there is not found.
        $this->put(route('lists.columns', ['list' => $list]), ['columns' => ['title', 'title']])->assertSessionHasErrors(['columns' => __('lists.columns.invalid')]);
        $this->put(route('lists.columns', ['list' => $list]), ['columns' => []])->assertSessionHasErrors('columns');
        $this->put(route('lists.columns', ['list' => $list]), ['columns' => 'title'])->assertStatus(400);
        $this->put(route('lists.columns', ['list' => 999999]), ['columns' => ['title']])->assertNotFound();

        $this->actingAs($this->reader)->put(route('lists.columns', ['list' => $list]), [])->assertSessionHasNoErrors();
        self::assertSame([['title', 'status'], false], $shown());
        // A search names its columns in its address.
        self::assertSame([false, true], [$this->found()['personal'], $this->found(['cols' => 'title'])['personal']]);
    }

    #[Requirement('FR-SER-016')]
    #[Requirement('FR-LST-017')]
    public function test_the_reader_chooses_the_colour_rule_of_any_result_in_its_address(): void
    {
        $found = $this->found(['colour' => 'status']);
        self::assertSame('status', $found['colour']['attribute'] ?? null);
        self::assertSame('default', $found['storedColour']);
        self::assertIsArray($found['colours']);
        self::assertSame(['name' => 'default', 'label' => __('lists.colour.default')], $found['colours'][0]);
        self::assertContains(['name' => 'series_member', 'label' => __('lists.colour.series_member')], $found['colours']);
        self::assertContains(['name' => 'status', 'label' => __('criteria.attribute.status')], $found['colours']);

        // The reader's rule replaces the one of the list, and `default` names the tenant's own.
        $list = $this->saved('By status', ['colour' => 'status']);
        $shown = fn (array $query): mixed => $this->props(route('lists.show', ['list' => $list, ...$query]))['result']['colour']['attribute'] ?? null;
        self::assertSame(['status', 'parishes', 'booking_kind'], [$shown([]), $shown(['colour' => 'parishes']), $shown(['colour' => 'default'])]);

        foreach (['title', 'single', 'Status', str_repeat('a', 41)] as $unknown) {
            $this->get(route('search.advanced', ['c' => [self::ANY], 'colour' => $unknown]))->assertStatus(400);
        }
        $this->get(route('search.advanced', ['c' => [self::ANY], 'colour' => ['status']]))->assertStatus(400);
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, array{token: int, label: string}> the colour of each booking by its title
     */
    private static function coloursOf(array $result): array
    {
        self::assertIsArray($result['bookings']);

        return array_combine(self::titlesOf($result), array_column($result['bookings'], 'colour'));
    }

    /** @return array<string, mixed> the result of a new list of everything with a colour rule */
    private function coloured(string $colour): array
    {
        $result = $this->props(route('lists.show', ['list' => $this->saved("By {$colour}", ['colour' => $colour])]))['result'];
        self::assertIsArray($result);

        /** @var array<string, mixed> $result */
        return $result;
    }

    #[Requirement('FR-LST-017')]
    #[Requirement('FR-SRC-011')]
    public function test_a_result_is_coloured_by_the_booking_kind_unless_its_list_names_another_rule(): void
    {
        $event = ['token' => 1, 'label' => __('bookings.kind.event')];
        $rental = ['token' => 2, 'label' => __('bookings.kind.rental')];
        $blocked = ['token' => 3, 'label' => __('bookings.kind.blocked_period')];
        $none = ['token' => 0, 'label' => __('lists.colour.none')];

        $found = $this->found();
        self::assertSame(['attribute' => 'booking_kind', 'label' => __('criteria.attribute.booking_kind'), 'legend' => [$event, $rental, $blocked]], $found['colour']);
        self::assertFalse($found['uncoloured']);
        self::assertSame(['Erntedank' => $event, 'Adventskonzert' => $event, 'Vesper' => $event, 'Geburtstag' => $rental, 'Umbau' => $blocked], self::coloursOf($found));
        // The legend names what the page shows.
        self::assertSame([$rental], $this->found(['q' => 'Geburtstag'])['colour']['legend'] ?? null);

        // A value takes the colour at its position in the declared order; no value the neutral one.
        $planned = ['token' => 1, 'label' => __('bookings.status.planned')];
        $confirmed = ['token' => 2, 'label' => __('bookings.status.confirmed')];
        $byStatus = $this->coloured('status');
        self::assertSame(['Adventskonzert' => $planned, 'Vesper' => $confirmed, 'Geburtstag' => $none, 'Umbau' => $none], self::coloursOf($byStatus));
        self::assertSame(['attribute' => 'status', 'label' => __('criteria.attribute.status'), 'legend' => [$planned, $confirmed, $none]], $byStatus['colour']);

        // Records take theirs by name: Baden stands before St. Martin.
        self::assertSame(
            ['Adventskonzert' => ['token' => 2, 'label' => 'St. Martin'], 'Vesper' => ['token' => 1, 'label' => 'Baden'], 'Geburtstag' => ['token' => 2, 'label' => 'St. Martin'], 'Umbau' => $none],
            self::coloursOf($this->coloured('parishes')),
        );
        // A length takes its colour among the lengths of the whole result.
        self::assertSame(
            ['Adventskonzert' => ['token' => 2, 'label' => '2:30'], 'Vesper' => ['token' => 1, 'label' => '1:00'], 'Geburtstag' => ['token' => 3, 'label' => '4:00'], 'Umbau' => ['token' => 4, 'label' => '144:00']],
            self::coloursOf($this->coloured('duration')),
        );
        // A series colours by the position in it, a conflict by its state, a start by its holiday.
        self::assertSame(['token' => 3, 'label' => __('series.position.none')], self::coloursOf($this->coloured('series'))['Vesper']);
        self::assertSame(['token' => 1, 'label' => __('search.conflict.none')], self::coloursOf($this->coloured('room_conflict'))['Vesper']);
        self::assertSame(['token' => 4, 'label' => __('search.holiday.neither')], self::coloursOf($this->coloured('start_date_holiday'))['Vesper']);
        self::assertSame(['token' => 7, 'label' => 'Sunday'], self::coloursOf($this->coloured('weekday_of_start'))['Adventskonzert']);
    }

    #[Requirement('FR-CAL-011')]
    #[Requirement('FR-LST-017')]
    public function test_a_value_takes_the_colour_the_tenant_assigned_and_the_others_the_free_ones_in_order(): void
    {
        $colours = $this->app->make(ColourAssignments::class);
        self::assertNull($colours->assign('booking_kind', ['rental' => 5]));
        self::assertNull($colours->assign('parishes', [$this->martin => 1]));

        $event = ['token' => 1, 'label' => __('bookings.kind.event')];
        $rental = ['token' => 5, 'label' => __('bookings.kind.rental')];
        $blocked = ['token' => 2, 'label' => __('bookings.kind.blocked_period')];
        self::assertSame([$event, $rental, $blocked], $this->found()['colour']['legend'] ?? null);
        // Baden would take 1 by its place; the colour St. Martin holds moves it to the next free one.
        self::assertSame(
            ['Adventskonzert' => ['token' => 1, 'label' => 'St. Martin'], 'Vesper' => ['token' => 2, 'label' => 'Baden']],
            array_intersect_key(self::coloursOf($this->coloured('parishes')), ['Adventskonzert' => 0, 'Vesper' => 0]),
        );
    }

    #[Requirement('FR-LST-017')]
    #[Requirement('FR-LST-018')]
    public function test_every_colour_rule_can_be_saved_and_one_the_tenant_no_longer_offers_is_said(): void
    {
        $this->get(route('lists.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('list.colour', 'default')
            ->where('colours', fn ($colours): bool => collect($colours)->pluck('name')->all() === ['booking_kind', 'status', 'weekday_of_start', 'duration', 'start_date_holiday', 'parishes', 'buildings', 'rooms', 'room_groups', 'room_conflict', 'series', 'publication_areas', 'organizer', 'role_assignment', 'equipment', 'equipment_conflict'])
            ->where('colours.0.label', __('criteria.attribute.booking_kind')));
        foreach (['buildings', 'rooms', 'room_groups', 'publication_areas', 'organizer', 'role_assignment', 'equipment', 'equipment_conflict'] as $rule) {
            $result = $this->coloured($rule);
            self::assertIsArray($result['colour']);
            self::assertSame($rule, $result['colour']['attribute']);
            foreach (self::coloursOf($result) as $title => $colour) {
                self::assertNotSame('', $colour['label'], "{$rule} {$title}");
                self::assertContains($colour, $result['colour']['legend']);
            }
        }

        $this->post(route('lists.store'), ['name' => 'Odd', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [], 'colour' => 'title'])
            ->assertSessionHasErrors(['colour' => __('search.fault.unknown_colour')]);
        // The form of an existing list shows its rule, and a form that names none keeps it.
        $id = $this->saved('By rooms again', ['colour' => 'rooms']);
        $this->get(route('lists.edit', ['list' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('list.colour', 'rooms'));
        $this->put(route('lists.update', ['list' => $id]), ['name' => 'By rooms again', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => []])->assertSessionHasNoErrors();
        $this->get(route('lists.edit', ['list' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('list.colour', 'rooms'));

        $catalog = $this->app->make(CriteriaCatalog::class);
        $rooms = $catalog->meaning('rooms');
        self::assertNotNull($rooms);
        $catalog->setActive($rooms->id, false);
        $shown = $this->props(route('lists.show', ['list' => $id]))['result'];
        self::assertIsArray($shown);
        self::assertNull($shown['colour']);
        self::assertTrue($shown['uncoloured']);
        self::assertSame([null], array_values(array_unique(array_column($shown['bookings'], 'colour'))));
        $this->get(route('lists.edit', ['list' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('colours', fn ($colours): bool => ! collect($colours)->pluck('name')->contains('rooms')));
    }

    #[Requirement('FR-LST-050')]
    #[Requirement('FR-LST-062')]
    public function test_weeks_and_months_are_named_before_their_first_booking_when_the_result_runs_by_start(): void
    {
        $before = static fn (array $result): array => array_combine(self::titlesOf($result), array_column($result['bookings'], 'before'));
        $week = static fn (int $week, int $year): string => __('lists.separator.week', ['week' => $week, 'year' => $year]);

        $both = $this->found(['sep' => 'week,month']);
        self::assertTrue($both['separable']);
        self::assertSame([
            'Erntedank' => ['November 2026', $week(44, 2026)],
            'Adventskonzert' => ['December 2026', $week(51, 2026)],
            'Vesper' => [$week(52, 2026)],
            'Geburtstag' => [],
            // The week of 4 January is the first of 2027.
            'Umbau' => ['January 2027', $week(1, 2027)],
        ], $before($both));
        // Separator rows are not counted.
        self::assertSame(5, $both['total']);
        self::assertSame(['December 2026'], $before($this->found(['sep' => 'month', 'q' => 'Vesper']))['Vesper']);
        self::assertSame([$week(52, 2026)], $before($this->found(['sep' => 'week', 'q' => 'Vesper']))['Vesper']);
        self::assertSame([[], [], [], [], []], array_values($before($this->found())));
        // Every page names the week and the month it begins in.
        self::assertSame(['Geburtstag' => ['December 2026', $week(52, 2026)]], $before($this->found(['sep' => 'week,month', 'size' => '25', 'q' => 'Geburtstag'])));
        // Descending by start they are named as well; by another order not at all.
        self::assertSame(['January 2027', $week(1, 2027)], array_values($before($this->found(['sep' => 'week,month', 'sort' => '-start'])))[0]);
        $byTitle = $this->found(['sep' => 'week,month', 'sort' => 'title']);
        self::assertFalse($byTitle['separable']);
        self::assertSame([[], [], [], [], []], array_values($before($byTitle)));
        self::assertSame('week,month', $this->search(['sep' => 'week,month'])['view']['sep'] ?? null);
        foreach (['day', 'month,week', 'week,'] as $unknown) {
            $this->get(route('search.advanced', ['c' => [self::ANY], 'sep' => $unknown]))->assertStatus(400);
        }
    }

    #[Requirement('FR-LST-052')]
    #[Requirement('FR-LST-053')]
    #[Requirement('FR-LST-054')]
    public function test_a_column_counts_the_whole_narrowed_result_by_its_values(): void
    {
        $text = static fn (string $label): array => ['t' => 'text', 'v' => $label];

        $plain = $this->found();
        self::assertNull($plain['statistic']);
        self::assertSame([true], array_values(array_unique(array_column($plain['columns'], 'counted'))));

        // The rental and the blocked period have no status; the blocked period occupies six days.
        $byStatus = $this->found(['stat' => 'status', 'size' => '25']);
        self::assertSame([
            'attribute' => 'status',
            'label' => __('criteria.attribute.status'),
            'rows' => [
                ['cell' => $text(__('lists.statistic.none')), 'bookings' => 2, 'days' => 7],
                ['cell' => $text(__('bookings.status.cancelled')), 'bookings' => 1, 'days' => 1],
                ['cell' => $text(__('bookings.status.confirmed')), 'bookings' => 1, 'days' => 1],
                ['cell' => $text(__('bookings.status.planned')), 'bookings' => 1, 'days' => 1],
            ],
        ], $byStatus['statistic']);
        // It covers the whole result, whatever page is shown, and follows the narrowing.
        self::assertSame($byStatus['statistic'], $this->found(['stat' => 'status', 'size' => '25', 'page' => '2'])['statistic']);
        self::assertSame([['cell' => $text(__('bookings.status.confirmed')), 'bookings' => 1, 'days' => 1]], $this->found(['stat' => 'status', 'q' => 'Vesper'])['statistic']['rows'] ?? null);

        // Rooms and parishes by their names, a start by its day, a title as it is.
        $rooms = $this->found(['stat' => 'rooms'])['statistic']['rows'] ?? [];
        self::assertSame([['cell' => $text('STM-SAAL Saal'), 'bookings' => 3, 'days' => 8], ['cell' => $text(__('lists.statistic.none')), 'bookings' => 2, 'days' => 2]], $rooms);
        $starts = $this->found(['stat' => 'start'])['statistic']['rows'] ?? [];
        self::assertContains(['cell' => ['t' => 'day', 'v' => strtotime('2026-12-20 12:00:00 UTC')], 'bookings' => 1, 'days' => 1], $starts);
        self::assertCount(5, $this->found(['stat' => 'title'])['statistic']['rows'] ?? []);
        $columns = $this->found(['cols' => 'title,duration,notice_board,created_by,internal_remarks', 'stat' => 'duration']);
        self::assertContains(['cell' => $text('2:30'), 'bookings' => 1, 'days' => 1], $columns['statistic']['rows'] ?? []);
        self::assertSame([true, true, true, true, false], array_column($columns['columns'], 'counted'));
        self::assertSame(
            [['cell' => $text(__('common.no')), 'bookings' => 4, 'days' => 9], ['cell' => $text(__('common.yes')), 'bookings' => 1, 'days' => 1]],
            $this->found(['cols' => 'title,notice_board', 'stat' => 'notice_board'])['statistic']['rows'] ?? null,
        );
        // What only some readers of a booking may see is not counted, and neither is what is no column of the result.
        self::assertNull($this->found(['cols' => 'title,internal_remarks', 'stat' => 'internal_remarks'])['statistic']);
        self::assertNull($this->found(['cols' => 'title', 'stat' => 'status'])['statistic']);
        self::assertSame('status', $this->search(['stat' => 'status'])['view']['stat'] ?? null);
        $this->get(route('search.advanced', ['c' => [self::ANY], 'stat' => 'Status!']))->assertStatus(400);
    }

    #[Requirement('FR-LST-052')]
    #[Requirement('FR-LST-058')]
    #[Requirement('FR-LST-059')]
    #[Requirement('FR-LST-064')]
    public function test_a_row_leads_on_and_shows_its_conflicts_its_documents_and_its_place_in_a_series(): void
    {
        $id = static fn (string $title): int => (int) DB::table('bookings')->where('title', $title)->value('id');
        [$concert, $vesper, $birthday] = [$id('Adventskonzert'), $id('Vesper'), $id('Geburtstag')];
        $me = $this->id($this->reader);
        $saal = DB::table('booking_rooms')->where('booking_id', $concert)->value('room_id');
        $series = (int) DB::table('booking_series')->insertGetId(['origin_booking_id' => $concert, 'interval_days' => 1, 'last_date' => '2026-12-21', 'created_by' => $me, 'created_at' => '2026-12-01 08:00:00', 'generated_at' => '2026-12-01 08:00:00']);
        DB::table('bookings')->whereIn('id', [$concert, $vesper])->update(['series_id' => $series]);
        $conflict = ['booking_id' => $concert, 'other_booking_id' => $birthday, 'resource_kind' => 'room', 'resource_id' => $saal, 'other_resource_id' => $saal, 'starts_at' => '2026-12-20 17:00:00', 'ends_at' => '2026-12-20 19:00:00', 'detected_at' => '2026-12-01 08:00:00', 'detected_by' => $me, 'resolved_at' => null];
        DB::table('booking_conflicts')->insert([['open_key' => 'a', 'type' => 'soft'] + $conflict, ['open_key' => 'b', 'type' => 'taken'] + $conflict, ['open_key' => 'c', 'type' => 'coupled'] + $conflict]);
        DB::table('booking_documents')->insert(['booking_id' => $concert, 'audience' => 'internal', 'file_name' => 'programm.pdf', 'stored_name' => 'a', 'type' => 'pdf', 'bytes' => 1, 'checksum' => str_repeat('0', 64), 'checked_by' => 'test', 'checked_at' => '2026-12-01 08:00:00', 'uploaded_by' => $me, 'uploaded_at' => '2026-12-01 08:00:00']);

        $result = $this->found(['cols' => 'title,room_conflict,equipment_conflict,document_type,occurrence_position']);
        self::assertIsArray($result['bookings']);
        $rows = array_column($result['bookings'], null, 'title');
        // A conflict is shown through the status badge with its label, the gravest first (guardrail U3).
        $hard = ['label' => __('search.conflict.hard'), 'tone' => 'danger'];
        $soft = ['label' => __('search.conflict.soft'), 'tone' => 'warning'];
        $none = ['label' => __('search.conflict.none'), 'tone' => 'neutral'];
        self::assertSame(['t' => 'badges', 'v' => '', 'badges' => [$hard, $soft]], $rows['Adventskonzert']['cells'][1]);
        self::assertSame(['t' => 'badges', 'v' => '', 'badges' => [$none]], $rows['Adventskonzert']['cells'][2]);
        self::assertSame([$hard, $soft], $rows['Geburtstag']['cells'][1]['badges']);
        self::assertSame([$none], $rows['Vesper']['cells'][1]['badges']);
        self::assertSame(['PDF', '', ''], [$rows['Adventskonzert']['cells'][3]['v'], $rows['Vesper']['cells'][3]['v'], $rows['Umbau']['cells'][3]['v']]);
        self::assertSame(
            [__('series.position.first'), __('series.position.member'), __('series.position.none')],
            [$rows['Adventskonzert']['cells'][4]['v'], $rows['Vesper']['cells'][4]['v'], $rows['Geburtstag']['cells'][4]['v']],
        );
        // Of these columns the document type alone has one value to order by.
        self::assertSame([true, false, false, true, false], array_column($result['columns'], 'sortable'));
        // The booking with a document stands first, the others follow by their start.
        self::assertSame(['Adventskonzert', 'Erntedank'], array_slice(self::titlesOf($this->found(['cols' => 'title,document_type', 'sort' => 'document_type'])), 0, 2));

        // A row leads to the availability of its rooms and equipment and to its series, where it has them.
        self::assertSame(
            ['Erntedank' => [false, null], 'Adventskonzert' => [true, $series], 'Vesper' => [false, $series], 'Geburtstag' => [true, null], 'Umbau' => [true, null]],
            array_map(static fn (array $row): array => [$row['resources'], $row['series']], $rows),
        );

        // A booking counts for each state it has open conflicts of, once; the blocked period occupies six days.
        $text = static fn (string $label): array => ['t' => 'text', 'v' => $label];
        self::assertSame([
            ['cell' => $text(__('search.conflict.none')), 'bookings' => 3, 'days' => 8],
            ['cell' => $text(__('search.conflict.hard')), 'bookings' => 2, 'days' => 2],
            ['cell' => $text(__('search.conflict.soft')), 'bookings' => 2, 'days' => 2],
        ], $this->found(['cols' => 'title,room_conflict', 'stat' => 'room_conflict'])['statistic']['rows'] ?? null);
        self::assertSame(
            [['cell' => $text(__('lists.statistic.none')), 'bookings' => 4, 'days' => 9], ['cell' => $text('PDF'), 'bookings' => 1, 'days' => 1]],
            $this->found(['cols' => 'title,document_type', 'stat' => 'document_type'])['statistic']['rows'] ?? null,
        );
        self::assertSame(
            [['cell' => $text(__('series.position.none')), 'bookings' => 3, 'days' => 8], ['cell' => $text(__('series.position.first')), 'bookings' => 1, 'days' => 1], ['cell' => $text(__('series.position.member')), 'bookings' => 1, 'days' => 1]],
            $this->found(['cols' => 'title,occurrence_position', 'stat' => 'occurrence_position'])['statistic']['rows'] ?? null,
        );

        // The gravest of the open conflicts colours a booking (CONFLICT is declared none, soft, hard, tight).
        self::assertSame(
            ['Adventskonzert' => ['token' => 3, 'label' => __('search.conflict.hard')], 'Vesper' => ['token' => 1, 'label' => __('search.conflict.none')]],
            array_intersect_key(self::coloursOf($this->coloured('room_conflict')), ['Adventskonzert' => true, 'Vesper' => true]),
        );

        // A list is saved with these columns.
        $list = $this->saved('Konflikte', ['columns' => [['a' => 'title'], ['a' => 'room_conflict'], ['a' => 'occurrence_position']], 'sort' => [['a' => 'start', 'd' => 'asc']]]);
        self::assertSame(['title', 'room_conflict', 'occurrence_position'], array_column($this->props(route('lists.show', $list))['result']['columns'] ?? [], 'attribute'));
    }
}
