<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Bookings;

use App\Adapters\Http\Bookings\BookingFilter;
use App\Adapters\Http\Bookings\BookingsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Application\ListFilter;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BlockReason;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\RentalStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\CatalogIds;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The filter of the booking list in its address (FR-BKG-032, ADR-0064). */
#[CoversClass(BookingFilter::class)]
#[CoversClass(BookingsController::class)]
#[CoversClass(ListFilter::class)]
final class BookingListFilterTest extends TestCase
{
    use CatalogIds;
    use TenantDatabases;

    private int $martin;

    private int $baden;

    private int $saal;

    private int $area;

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
        $area = $this->app->make(BookingCatalogs::class)->addArea('Gottesdienste', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->area = $area;

        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::MaintainResources)]);
        $this->actingAs($account);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $event = ['kind' => 'event', 'organizer' => $anna, 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'status' => 'planned'];
        foreach ([
            [...$event, 'title' => 'Adventskonzert', 'parishes' => [$martin], 'rooms' => [$saal], 'publication_areas' => [$area]],
            [...$event, 'title' => 'Vesper', 'status' => 'confirmed', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00', 'parishes' => [$baden]],
            ['kind' => 'rental', 'title' => 'Geburtstag', 'start' => '2026-12-22T10:00', 'duration' => 240, 'rental_status' => $this->catalogId(RentalStatus::Requested), 'external_party_name' => 'Familie Huber', 'parishes' => [$martin], 'rooms' => [$saal]],
            ['kind' => 'blocked_period', 'title' => 'Umbau', 'start' => '2027-01-04T00:00', 'end' => '2027-01-10T00:00', 'block_reason' => $this->catalogId(BlockReason::Renovation), 'rooms' => [$saal]],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return list<string> the titles the filtered list shows
     */
    private function titles(array $filter): array
    {
        $titles = [];
        $this->get(route('bookings.index', $filter))->assertOk()->assertInertia(function (Assert $page) use (&$titles): void {
            $props = $page->toArray()['props'];
            $titles = array_column(is_array($props['bookings'] ?? null) ? $props['bookings'] : [], 'title');
        });

        return $titles;
    }

    #[Requirement('FR-BKG-032')]
    public function test_the_list_states_the_applicable_kinds_of_every_criterion(): void
    {
        $this->get(route('bookings.index'))->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 4)
            ->where('total', 4)
            ->where('filter', [])
            ->where('refusal', null)
            ->has('criteria', 11)
            ->where('criteria.0.name', 'booking_kind')
            ->where('criteria.0.kinds', ['event', 'rental', 'blocked_period'])
            ->where('criteria.0.options.1', ['value' => 'rental', 'label' => __('bookings.kind.rental')])
            ->where('criteria.1.options', [['value' => (string) $this->martin, 'label' => 'St. Martin'], ['value' => (string) $this->baden, 'label' => 'Baden']])
            ->where('criteria.2.options.0', ['value' => (string) $this->saal, 'label' => 'STM-SAAL Saal'])
            ->where('criteria.4.name', 'status')
            ->where('criteria.4.kinds', ['event'])
            ->where('criteria.5.options', [['value' => 'none', 'label' => __('bookings.filter.no_area')], ['value' => (string) $this->area, 'label' => __('catalogs.layer.website').': Gottesdienste']])
            ->where('criteria.6.options.0', ['value' => 'none', 'label' => __('series.position.none')])
            ->where('criteria.7.kinds', ['rental'])
            ->where('criteria.8.kinds', ['blocked_period']));
    }

    #[Requirement('FR-BKG-032')]
    #[Requirement('FR-EVT-021')]
    public function test_a_criterion_returns_only_bookings_of_the_kinds_it_applies_to(): void
    {
        self::assertSame(['Adventskonzert', 'Geburtstag', 'Umbau'], $this->titles(['rooms' => [$this->saal]]));
        self::assertSame(['Adventskonzert', 'Geburtstag'], $this->titles(['parishes' => [$this->martin]]));
        self::assertSame(['Geburtstag', 'Umbau'], $this->titles(['booking_kind' => ['rental', 'blocked_period']]));
        self::assertSame(['Vesper'], $this->titles(['status' => ['confirmed']]));
        self::assertSame(['Adventskonzert', 'Vesper'], $this->titles(['occurrence_position' => ['none']]));
        self::assertSame(['Geburtstag'], $this->titles(['rental_status' => [$this->catalogId(RentalStatus::Requested)]]));
        self::assertSame(['Umbau'], $this->titles(['blocked_reason' => [$this->catalogId(BlockReason::Renovation)]]));
        self::assertSame(['Vesper'], $this->titles(['publication_areas' => ['none']]), 'Events without an area; no rental and no blocked period.');
        self::assertSame(['Adventskonzert'], $this->titles(['publication_areas' => [$this->area], 'rooms' => [$this->saal]]));
        self::assertSame([], $this->titles(['status' => ['planned'], 'parishes' => [$this->baden]]));

        $this->get(route('bookings.index', ['status' => ['confirmed']]))->assertInertia(fn (Assert $page) => $page
            ->where('filter', ['status' => ['confirmed']])
            ->where('total', 4));
    }

    #[Requirement('FR-BKG-032')]
    public function test_a_criterion_on_a_kind_it_does_not_apply_to_is_refused_with_the_kinds_it_applies_to(): void
    {
        $this->get(route('bookings.index', ['booking_kind' => ['rental'], 'status' => ['planned']]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('bookings', [])
            ->where('refusal', ['criterion' => 'status', 'kinds' => ['event']]));
        $this->get(route('bookings.index', ['booking_kind' => ['rental', 'event'], 'status' => ['planned']]))->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 1)
            ->where('refusal', null));
    }

    #[Requirement('NFR-SEC-026')]
    public function test_an_unknown_criterion_or_value_in_the_address_is_invalid_input(): void
    {
        $this->get(route('bookings.index', ['colour' => 'red']))->assertStatus(400);
        $this->get(route('bookings.index', ['status' => ['done']]))->assertStatus(400);
        $this->get(route('bookings.index', ['rooms' => [9999]]))->assertStatus(400);
        $this->get(route('bookings.index', ['rooms' => (string) $this->saal]))->assertOk();
    }
}
