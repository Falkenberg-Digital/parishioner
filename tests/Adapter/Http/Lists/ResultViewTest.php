<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\Lists\ListCells;
use App\Adapters\Http\Lists\ListPresentation;
use App\Adapters\Http\Lists\ListResults;
use App\Adapters\Http\Lists\ListsController;
use App\Adapters\Http\Lists\SearchController;
use App\Adapters\Http\Lists\ViewState;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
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
#[CoversClass(ListPresentation::class)]
#[CoversClass(ViewState::class)]
#[CoversClass(SearchController::class)]
#[CoversClass(ListsController::class)]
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
        return $this->props(route('search.index', ['c' => [self::ANY], ...$query]));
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
        $this->get(route('search.index', ['c' => [self::ANY], 'cols' => implode(',', array_fill(0, 21, 'title'))]))->assertStatus(400);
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
        self::assertSame(['sort' => '', 'page' => 3, 'size' => 25, 'past' => false, 'pastDefault' => true, 'q' => 'Orgel', 'parish' => $this->martin, 'from' => '2026-12-01', 'until' => '2026-12-31', 'cols' => '', 'sizes' => [25, 50, 100, 200]], $props['view']);
        self::assertIsArray($props['result']);
        // A page beyond the last shows the last.
        self::assertSame([1, 1, 1, 1], [$props['result']['total'], $props['result']['page'], $props['result']['first'], $props['result']['last']]);
        self::assertSame([['value' => $this->baden, 'label' => 'Baden'], ['value' => $this->martin, 'label' => 'St. Martin']], collect($props['result']['parishes'])->sortBy('label')->values()->all());
        self::assertSame([0, 0], [$this->found(['q' => 'nirgends'])['first'], $this->found(['q' => 'nirgends'])['last']]);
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
            $this->get(route('search.index', ['c' => [self::ANY], ...$query]))->assertStatus(400);
        }
        $this->get(route('search.index', ['c' => [self::ANY], 'q' => str_repeat('ü', 200), 'page' => '0', 'past' => '1', 'size' => '200']))->assertOk();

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
            ['attribute' => 'title', 'label' => 'Anlass', 'width' => 'wide', 'sortable' => true],
            ['attribute' => 'parishes', 'label' => __('criteria.attribute.parishes'), 'width' => 'medium', 'sortable' => true],
            ['attribute' => 'title', 'label' => __('criteria.attribute.title'), 'width' => 'wide', 'sortable' => true],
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
}
