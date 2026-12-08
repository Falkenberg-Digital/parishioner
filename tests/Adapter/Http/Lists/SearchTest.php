<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Lists\CriteriaForm;
use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\Lists\ListResults;
use App\Adapters\Http\Lists\SearchChoices;
use App\Adapters\Http\Lists\SearchController;
use App\Adapters\Http\Lists\SearchState;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\ResultCells;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The ad-hoc search in the address of its page (ADR-0078). */
#[CoversClass(SearchController::class)]
#[CoversClass(SearchState::class)]
#[CoversClass(SearchChoices::class)]
#[CoversClass(CriteriaForm::class)]
#[CoversClass(ListResults::class)]
#[CoversClass(ListReaders::class)]
final class SearchTest extends TestCase
{
    use CatalogIds;
    use ResultCells;
    use TenantDatabases;

    private int $martin;

    private int $baden;

    private int $saal;

    private int $anna;

    protected function setUp(): void
    {
        parent::setUp();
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
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        self::assertIsInt($saal);
        $this->saal = $saal;

        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::MaintainResources)]);
        $this->actingAs($account);
        $this->anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $event = ['kind' => 'event', 'organizer' => $this->anna, 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'status' => 'planned'];
        foreach ([
            [...$event, 'title' => 'Adventskonzert', 'topic' => 'Bach', 'parishes' => [$martin], 'rooms' => [$saal]],
            [...$event, 'title' => 'Vesper', 'status' => 'confirmed', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00', 'parishes' => [$baden]],
            ['kind' => 'rental', 'title' => 'Geburtstag', 'start' => '2026-12-22T10:00', 'duration' => 240, 'rental_status' => $this->catalogId(RentalStatus::Requested), 'external_party_name' => 'Familie Huber', 'parishes' => [$martin], 'rooms' => [$saal]],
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
        $this->get(route('search.advanced', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('search/Search');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $more
     * @return list<string> the titles found
     */
    private function titles(array $rows, array $more = []): array
    {
        $props = $this->search(['c' => $rows, ...$more]);
        self::assertSame([], $props['problems']);
        $result = $props['result'];
        self::assertIsArray($result);
        self::assertIsArray($result['bookings']);
        self::assertSame(count($result['bookings']), $result['total']);

        return self::titlesOf($result);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $more
     * @return list<array{row: ?int, fault: string}> the problems; a search with one never has a result
     */
    private function problems(array $rows, array $more = []): array
    {
        $props = $this->search(['c' => $rows, ...$more]);
        self::assertNull($props['result']);

        /** @var list<array{row: ?int, fault: string}> */
        return $props['problems'];
    }

    public function test_the_search_needs_a_session(): void
    {
        auth()->logout();

        $this->get(route('search.advanced'))->assertRedirect(route('login'));
    }

    #[Requirement('FR-SRC-004')]
    #[Requirement('FR-SRC-006')]
    #[Requirement('FR-SRC-015')]
    #[Requirement('FR-SRC-017')]
    #[Requirement('FR-SRC-022')]
    #[Requirement('FR-BKG-032')]
    public function test_the_page_offers_the_catalog_with_what_its_values_are_chosen_from(): void
    {
        $this->get(route('search.advanced'))->assertInertia(fn (Assert $page) => $page
            ->component('search/Search')
            ->where('search', ['kinds' => ['event', 'rental', 'blocked_period'], 'rows' => []])
            ->where('view', ['sort' => '', 'page' => 1, 'size' => 50, 'past' => true, 'pastDefault' => true, 'q' => '', 'parish' => null, 'from' => null, 'until' => null, 'cols' => '', 'sep' => '', 'stat' => '', 'colour' => '', 'sizes' => [25, 50, 100, 200], 'limited' => false])
            ->where('problems', [])
            // Without a row nothing is searched (FR-SRC-004 criterion 4).
            ->where('result', null)
            ->where('common', ['full_text', 'start', 'parishes', 'rooms', 'status', 'involved_persons'])
            ->where('sections.0', 'time_and_kind')
            ->where('criteria.0.name', 'booking_kind')
            ->where('criteria.0.label', __('criteria.attribute.booking_kind'))
            ->where('criteria.0.type', 'enum')
            ->where('criteria.0.operators', ['is_one_of', 'is_none_of', 'is_empty', 'is_not_empty'])
            ->where('criteria.0.kinds', ['event', 'rental', 'blocked_period'])
            ->where('criteria.0.choices', 'booking_kind')
            ->where('choices.booking_kind.1', ['value' => 'rental', 'label' => __('bookings.kind.rental')])
            ->where('choices.status.0', ['value' => 'planned', 'label' => __('bookings.status.planned')])
            ->where('choices.weekday_of_start.0', ['value' => 1, 'label' => 'Monday'])
            ->where('choices.start_date_holiday.0', ['value' => 'public_holiday', 'label' => __('search.holiday.public_holiday')])
            ->where('choices.room_conflict.0', ['value' => 'none', 'label' => __('search.conflict.none')])
            ->where('choices.document_type.0', ['value' => 'pdf', 'label' => 'PDF'])
            ->where('choices.parish', [['value' => $this->martin, 'label' => 'St. Martin'], ['value' => $this->baden, 'label' => 'Baden']])
            ->where('choices.room', [['value' => $this->saal, 'label' => 'STM-SAAL Saal']])
            ->where('choices.room_group.0.label', 'Zentrum')
            ->where('choices.building.0.label', 'Pfarreizentrum')
            // Every person the directory shows the user (ADR-0078 item 7).
            ->has('choices.person', 3)
            ->where('choices.person.0', ['value' => 'me', 'label' => __('search.me')])
            ->where('choices.person', fn ($people): bool => collect($people)->contains(['value' => $this->anna, 'label' => 'Anna Muster']))
            ->where('choices.rental_status.0.value', $this->catalogId(RentalStatus::Requested))
            ->has('choices.role')
            ->has('choices.series', 0));
    }

    #[Requirement('FR-SRC-005')]
    #[Requirement('FR-SRC-008')]
    #[Requirement('FR-SRC-018')]
    public function test_rows_are_linked_by_and_and_or_in_their_order(): void
    {
        $saal = ['a' => 'rooms', 'o' => 'contains_any_of', 'v' => [$this->saal]];
        $martin = ['a' => 'parishes', 'o' => 'contains_any_of', 'v' => [$this->martin]];
        $confirmed = ['a' => 'status', 'o' => 'is_one_of', 'v' => ['confirmed']];
        $rental = ['a' => 'booking_kind', 'o' => 'is_one_of', 'v' => ['rental']];

        self::assertSame(['Adventskonzert', 'Geburtstag', 'Umbau'], $this->titles([$saal]));
        self::assertSame(['Adventskonzert', 'Geburtstag'], $this->titles([$saal, [...$martin, 'l' => 'and']]));
        self::assertSame(['Adventskonzert', 'Vesper', 'Geburtstag', 'Umbau'], $this->titles([$saal, [...$confirmed, 'l' => 'or']]), 'Each booking once, by start.');
        // In row order: (confirmed or in the hall) and a rental; never confirmed or (in the hall and a rental).
        self::assertSame(['Geburtstag'], $this->titles([$confirmed, [...$saal, 'l' => 'or'], [...$rental, 'l' => 'and']]));

        // The state read from the address is handed back as it stands, the linkage of every row included.
        $props = $this->search(['c' => [$saal, [...$confirmed, 'l' => 'or']], 'size' => '25']);
        self::assertSame([
            ['a' => 'rooms', 'o' => 'contains_any_of', 'l' => 'and', 'v' => [(string) $this->saal], 'r' => null],
            ['a' => 'status', 'o' => 'is_one_of', 'l' => 'or', 'v' => ['confirmed'], 'r' => null],
        ], is_array($props['search']) ? $props['search']['rows'] : null);
        self::assertSame(25, is_array($props['view']) ? $props['view']['size'] : null);
    }

    #[Requirement('FR-SRC-008')]
    public function test_a_result_names_start_kind_state_and_rooms_and_stores_nothing(): void
    {
        // The first reading of the criteria catalog writes the tenant's rows of the shipped entries.
        $this->search([]);
        $written = [];
        DB::listen(static function (QueryExecuted $query) use (&$written): void {
            if (preg_match('/^\s*(insert|update|delete|replace)\b/i', $query->sql) === 1) {
                $written[] = $query->sql;
            }
        });
        $props = $this->search(['c' => [['a' => 'title', 'o' => 'starts_with', 'v' => ['Geb']]]]);

        self::assertSame([], $written);
        $result = $props['result'];
        self::assertIsArray($result);
        self::assertSame(1, $result['total']);
        self::assertSame(1, $result['pages']);
        self::assertIsArray($result['bookings']);
        $booking = $result['bookings'][0];
        self::assertIsArray($booking);
        self::assertSame(['rental', null], [$booking['kind'], $booking['status']]);
        self::assertSame(['key' => 'requested', 'name' => __('catalogs.default.rental_status.requested')], $booking['rentalStatus']);
        // The default columns of a search (ADR-0080 item 2).
        self::assertSame(['start', 'title', 'booking_kind', 'status', 'rooms', 'parishes'], array_column($result['columns'], 'attribute'));
        self::assertSame(__('criteria.attribute.rooms'), $result['columns'][4]['label']);
        self::assertSame(['Geburtstag'], self::titlesOf($result));
        self::assertSame([__('bookings.kind.rental')], self::column($result, 'booking_kind'));
        self::assertSame(['STM-SAAL'], self::column($result, 'rooms'));
        self::assertSame(['St. Martin'], self::column($result, 'parishes'));
        self::assertSame([1, 1], [$result['first'], $result['last']]);
    }

    #[Requirement('FR-SRC-007')]
    #[Requirement('FR-BKG-032')]
    public function test_a_search_covers_the_selected_kinds_and_refuses_a_criterion_of_none_of_them(): void
    {
        $saal = ['a' => 'rooms', 'o' => 'contains_any_of', 'v' => [$this->saal]];
        $status = ['a' => 'status', 'o' => 'is_one_of', 'v' => ['planned']];

        self::assertSame(['Geburtstag', 'Umbau'], $this->titles([$saal], ['kinds' => 'rental,blocked_period']));
        self::assertSame(['Umbau'], $this->titles([$saal], ['kinds' => 'blocked_period']));
        // The status belongs to events: with an event selected it may be used, without one not.
        self::assertSame(['Adventskonzert'], $this->titles([$status], ['kinds' => 'event,rental']));
        self::assertSame([['row' => 1, 'fault' => 'not_applicable']], $this->problems([$saal, $status], ['kinds' => 'rental']));
        self::assertSame([['row' => 0, 'fault' => 'not_applicable']], $this->problems([$status], ['kinds' => 'blocked_period']));
        self::assertSame([['row' => null, 'fault' => 'unknown_kind']], $this->problems([$saal], ['kinds' => 'event,feast']));
    }

    #[Requirement('FR-SRC-019')]
    #[Requirement('FR-SRC-020')]
    public function test_a_row_with_a_wrong_value_is_refused_by_its_position(): void
    {
        $fine = ['a' => 'title', 'o' => 'contains', 'v' => ['e']];
        $refused = static fn (string $fault): array => [['row' => 1, 'fault' => $fault]];

        self::assertSame($refused('value'), $this->problems([$fine, ['a' => 'rooms', 'o' => 'contains_any_of', 'v' => ['saal']]]));
        self::assertSame($refused('value'), $this->problems([$fine, ['a' => 'start', 'o' => 'on', 'v' => ['20.12.2026']]]));
        self::assertSame($refused('value'), $this->problems([$fine, ['a' => 'status', 'o' => 'is_one_of', 'v' => ['postponed']]]));
        self::assertSame($refused('range'), $this->problems([$fine, ['a' => 'start', 'o' => 'between', 'v' => ['2026-12-31', '2026-12-01']]]));
        self::assertSame($refused('value_count'), $this->problems([$fine, ['a' => 'rooms', 'o' => 'contains_any_of']]), 'A set without a value.');
        self::assertSame($refused('value_count'), $this->problems([$fine, ['a' => 'title', 'o' => 'contains']]), 'A missing value is never a match-all.');
        self::assertSame($refused('value_count'), $this->problems([$fine, ['a' => 'title', 'o' => 'contains', 'v' => ['  ']]]), 'Nor is an empty one.');
        self::assertSame($refused('value_count'), $this->problems([$fine, ['a' => 'start', 'o' => 'between', 'v' => ['', '2026-12-01']]]));
        self::assertSame($refused('operator'), $this->problems([$fine, ['a' => 'title', 'o' => 'on', 'v' => ['x']]]));
        self::assertSame($refused('operator'), $this->problems([$fine, ['a' => 'title', 'o' => 'resembles', 'v' => ['x']]]));
        self::assertSame($refused('unknown_linkage'), $this->problems([$fine, [...$fine, 'l' => 'prioritised_and']]), 'An ad-hoc search links by "and" and "or" only.');
        self::assertSame($refused('role'), $this->problems([$fine, ['a' => 'title', 'o' => 'contains', 'v' => ['x'], 'r' => '1']]));
        self::assertSame($refused('role'), $this->problems([$fine, ['a' => 'role_assignment', 'o' => 'contains_any_of', 'v' => [$this->anna], 'r' => 'x']]));
    }

    #[Requirement('FR-SRC-020')]
    #[Requirement('FR-SRC-006')]
    public function test_the_operators_without_a_value_and_the_typed_values_are_understood(): void
    {
        self::assertSame(['Vesper', 'Geburtstag', 'Umbau'], $this->titles([['a' => 'topic', 'o' => 'is_empty']]));
        self::assertSame(['Adventskonzert'], $this->titles([['a' => 'topic', 'o' => 'is_not_empty']]));
        self::assertSame(['Adventskonzert', 'Vesper'], $this->titles([['a' => 'start', 'o' => 'between', 'v' => ['2026-12-20', '2026-12-21']]]));
        self::assertSame(['Vesper'], $this->titles([['a' => 'start', 'o' => 'after', 'v' => ['2026-12-21T16:00']], ['a' => 'start', 'o' => 'before', 'v' => ['2026-12-22']]]));
        self::assertSame([], $this->titles([['a' => 'start', 'o' => 'on', 'v' => ['today-4000']]]));
        self::assertSame(['Vesper'], $this->titles([['a' => 'duration', 'o' => 'shorter_than', 'v' => ['90']]]));
        self::assertSame(['Geburtstag'], $this->titles([['a' => 'rental_status', 'o' => 'is_one_of', 'v' => [$this->catalogId(RentalStatus::Requested)]]]));
        self::assertSame(['Adventskonzert', 'Vesper'], $this->titles([['a' => 'involved_persons', 'o' => 'contains_any_of', 'v' => [$this->anna]]]));
        // "Me" is whoever reads: the signed-in account organizes nothing.
        self::assertSame([], $this->titles([['a' => 'involved_persons', 'o' => 'contains_any_of', 'v' => ['me']]]));
        self::assertSame(['Adventskonzert', 'Vesper'], $this->titles([['a' => 'involved_persons', 'o' => 'contains_none_of', 'v' => ['me']]], ['kinds' => 'event']));
        // 20 December 2026 is a Sunday.
        self::assertSame(['Adventskonzert'], $this->titles([['a' => 'weekday_of_start', 'o' => 'is_one_of', 'v' => ['7']]]));
    }

    #[Requirement('FR-SRC-021')]
    public function test_the_full_text_criterion_finds_words_by_their_beginning(): void
    {
        self::assertSame(['Adventskonzert'], $this->titles([['a' => 'full_text', 'o' => 'contains', 'v' => ['bach advent']]]));
        self::assertSame([], $this->titles([['a' => 'full_text', 'o' => 'contains', 'v' => ['konzert']]]), 'A word is matched from its beginning.');
        self::assertSame([['row' => 0, 'fault' => 'operator']], $this->problems([['a' => 'full_text', 'o' => 'equals', 'v' => ['bach']]]));
    }

    #[Requirement('FR-SRC-018')]
    public function test_an_attribute_the_tenant_does_not_offer_is_named_and_nothing_is_returned(): void
    {
        $catalog = $this->app->make(CriteriaCatalog::class);
        $topic = $catalog->meaning('topic');
        self::assertNotNull($topic);
        $catalog->setActive($topic->id, false);

        $rows = [['a' => 'title', 'o' => 'contains', 'v' => ['e']], ['a' => 'topic', 'o' => 'is_empty'], ['a' => 'collection', 'o' => 'is_empty'], ['a' => 'mood', 'o' => 'is_empty']];
        $props = $this->search(['c' => $rows]);

        self::assertNull($props['result']);
        self::assertSame([['row' => 1, 'fault' => 'unknown_attribute'], ['row' => 2, 'fault' => 'unknown_attribute'], ['row' => 3, 'fault' => 'unknown_attribute']], $props['problems']);
        self::assertIsArray($props['criteria']);
        self::assertNotContains('topic', array_column($props['criteria'], 'name'));
        self::assertNotContains('collection', array_column($props['criteria'], 'name'), 'An attribute that waits for its feature.');
    }

    #[Requirement('FR-SRC-018')]
    #[Requirement('FR-LST-044')]
    #[Requirement('FR-LST-045')]
    public function test_the_result_comes_in_pages_of_the_size_the_address_names(): void
    {
        for ($day = 1; $day <= 24; $day++) {
            $this->post(route('bookings.store'), ['kind' => 'blocked_period', 'title' => "Sperre {$day}", 'start' => sprintf('2027-03-%02dT08:00', $day), 'end' => sprintf('2027-03-%02dT09:00', $day), 'block_reason' => $this->catalogId(BlockReason::Renovation), 'rooms' => [$this->saal]])->assertSessionHasNoErrors();
        }
        $rows = [['a' => 'rooms', 'o' => 'contains_any_of', 'v' => [$this->saal]]];
        $page = function (array $more) use ($rows): array {
            $result = $this->search(['c' => $rows, ...$more])['result'];
            self::assertIsArray($result);
            self::assertIsArray($result['bookings']);

            return [$result['total'], $result['pages'], $result['page'], $result['first'], $result['last'], self::titlesOf($result)[0] ?? null];
        };

        self::assertSame([27, 1, 1, 1, 27, 'Adventskonzert'], $page([]));
        self::assertSame([27, 2, 1, 1, 25, 'Adventskonzert'], $page(['size' => '25']));
        self::assertSame([27, 2, 2, 26, 27, 'Sperre 23'], $page(['size' => '25', 'page' => '2']));
        // A page beyond the last shows the last (ADR-0080 item 7).
        self::assertSame([27, 2, 2, 26, 27, 'Sperre 23'], $page(['size' => '25', 'page' => '9']));
        self::assertSame([27, 1, 1, 1, 27, 'Adventskonzert'], $page(['page' => '0']));
        // A size the page does not offer is refused (ADR-0080 item 5).
        $this->get(route('search.advanced', ['c' => $rows, 'size' => '7']))->assertStatus(400);
    }

    #[Requirement('FR-SRC-018')]
    public function test_an_address_the_page_does_not_know_is_refused(): void
    {
        $this->get(route('search.advanced', ['tenant' => 'x']))->assertStatus(400);
        // A malformed row is a refused row, never an error page.
        self::assertSame([['row' => 0, 'fault' => 'unknown_attribute']], $this->problems(['x']));
        self::assertSame([['row' => 0, 'fault' => 'unknown_attribute']], $this->problems([['a' => ['x'], 'o' => ['y'], 'v' => [['z']]]]));
    }
}
