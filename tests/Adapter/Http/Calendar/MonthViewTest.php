<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Calendar;

use App\Adapters\Http\Calendar\CalendarContent;
use App\Adapters\Http\Calendar\CalendarController;
use App\Adapters\Http\Calendar\CalendarState;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\ResourceKind;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The month view of the calendar (ADR-0085 item 19): rows of lists or of resources, kept in the
 * address, over the days of one month.
 */
#[CoversClass(CalendarController::class)]
#[CoversClass(CalendarState::class)]
#[CoversClass(CalendarContent::class)]
final class MonthViewTest extends TestCase
{
    use TenantDatabases;

    private Authenticatable $reader;

    private int $saal;

    private int $foyer;

    private int $kapelle;

    private int $beamer;

    protected function setUp(): void
    {
        parent::setUp();
        // It is Thursday, 10 December 2026.
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($martin, 'Pfarreizentrum', 'Kirchplatz 1'));
        self::assertIsInt($building);
        $zentrum = $catalog->addGroup('Zentrum');
        $kirche = $catalog->addGroup('Kirche');
        self::assertIsInt($zentrum);
        self::assertIsInt($kirche);
        $saal = $catalog->addRoom(new RoomDetails($building, $zentrum, 'STM-SAAL', 'Saal'));
        $foyer = $catalog->addRoom(new RoomDetails($building, $zentrum, 'STM-FOYER', 'Foyer'));
        $kapelle = $catalog->addRoom(new RoomDetails($building, $kirche, 'STM-KAP', 'Kapelle'));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($kapelle);
        self::assertIsInt($beamer);
        [$this->saal, $this->foyer, $this->kapelle, $this->beamer] = [$saal, $foyer, $kapelle, $beamer];
        self::assertNull($catalog->setActive(ResourceKind::Room, $kapelle, false));

        $this->reader = AccountFactory::new()->withTwoFactor()->create();
        $id = $this->reader->getAuthIdentifier();
        self::assertIsInt($id);
        $this->app->make(Permissions::class)->replace($id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($this->reader);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $event = ['kind' => 'event', 'organizer' => $anna, 'status' => 'planned', 'parishes' => [$martin]];
        foreach ([
            [...$event, 'title' => 'Rorate', 'start' => '2026-12-08T06:30', 'end' => '2026-12-08T07:30', 'rooms' => [$saal], 'equipment' => [$beamer]],
            [...$event, 'title' => 'Lager', 'start' => '2026-11-28T15:00', 'end' => '2026-12-02T11:00'],
            [...$event, 'title' => 'Silvester', 'start' => '2026-12-31T20:00', 'end' => '2027-01-01T02:00', 'rooms' => [$foyer]],
            [...$event, 'title' => 'Januar', 'start' => '2027-01-05T10:00', 'end' => '2027-01-05T11:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function month(array $query = []): array
    {
        $props = [];
        $this->get(route('calendar.month', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('calendar/Month');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return list<array<string, mixed>>
     */
    private static function rows(array $props): array
    {
        $rows = $props['rows'];
        self::assertIsArray($rows);

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>|null
     */
    private static function titles(array $row): ?array
    {
        $result = $row['result'];
        if ($result === null) {
            return null;
        }
        self::assertIsArray($result);
        self::assertIsArray($result['bookings']);

        return array_map(static fn (mixed $booking): string => is_array($booking) && is_string($booking['title']) ? $booking['title'] : '', $result['bookings']);
    }

    #[Requirement('FR-CAL-024')]
    #[Requirement('FR-CAL-035')]
    public function test_the_month_view_shows_the_bookings_that_occupy_its_days(): void
    {
        $props = $this->month(['list' => 'all', 'date' => '2026-12-24']);

        self::assertSame('month', $props['view']);
        self::assertSame(['week', 'month', 'day', 'year'], $props['views']);
        self::assertSame(['year' => 2026, 'month' => 12], $props['month']);
        self::assertIsArray($props['days']);
        self::assertCount(31, $props['days']);
        self::assertSame('2026-12-01', $props['days'][0]);
        self::assertSame(['previousYear' => '2025-12-01', 'previous' => '2026-11-01', 'next' => '2027-01-01', 'nextYear' => '2027-12-01'], $props['steps']);
        self::assertSame(10, $props['maxRows']);
        self::assertSame([], $props['resources']);
        $rows = self::rows($props);
        self::assertCount(1, $rows);
        self::assertSame(1, $rows[0]['number']);
        self::assertFalse($rows[0]['hidden']);
        // Bookings that began before the month or end after it are in; January is not.
        self::assertSame(['Lager', 'Rorate', 'Silvester'], self::titles($rows[0]));
        $result = $rows[0]['result'];
        self::assertIsArray($result);
        self::assertIsArray($result['bookings']);
        self::assertIsArray($result['bookings'][1]);
        self::assertSame(["room:{$this->saal}", "equipment:{$this->beamer}"], $result['bookings'][1]['resources']);
    }

    #[Requirement('FR-CAL-026')]
    #[Requirement('FR-CAL-027')]
    #[Requirement('FR-CAL-028')]
    public function test_further_rows_have_their_own_lists_and_a_hidden_row_is_not_evaluated(): void
    {
        $props = $this->month(['list' => 'all', 'rows' => 'all,999999', 'hidden' => '2', 'date' => '2026-12-01']);
        self::assertSame(['date' => '2026-12-01', 'hidden' => '2', 'list' => 'all', 'rows' => 'all,999999'], $props['state']);
        $rows = self::rows($props);
        self::assertSame([1, 2, 3], array_column($rows, 'number'));
        self::assertSame([false, true, false], array_column($rows, 'hidden'));
        self::assertSame(['Lager', 'Rorate', 'Silvester'], self::titles($rows[0]));
        self::assertNull(self::titles($rows[1]));
        // A list the reader may not see, or that is gone, keeps its row and says so.
        self::assertIsArray($rows[2]['list']);
        self::assertFalse($rows[2]['list']['available']);
        self::assertNull(self::titles($rows[2]));
    }

    #[Requirement('FR-CAL-003')]
    #[Requirement('FR-CAL-026')]
    public function test_a_malformed_row_hidden_title_or_resource_parameter_is_refused(): void
    {
        foreach ([
            ['rows' => 'abc'],
            ['rows' => 'all,,1'],
            ['rows' => implode(',', array_fill(0, CalendarState::MAX_ROWS, 'all'))],
            ['hidden' => '2'],
            ['hidden' => '0'],
            ['hidden' => 'x'],
            ['titles' => 'no'],
            ['by' => 'room'],
        ] as $query) {
            $this->get(route('calendar.month', $query))->assertBadRequest();
        }
        // Nine further rows make ten; the defaults are left out of the address.
        $this->get(route('calendar.month', ['rows' => implode(',', array_fill(0, CalendarState::MAX_ROWS - 1, 'all'))]))->assertOk();
        self::assertSame(['by' => 'resource', 'titles' => '0'], $this->month(['titles' => '0', 'by' => 'resource'])['state']);
        self::assertSame([], $this->month(['titles' => '1', 'by' => 'list'])['state']);
    }

    #[Requirement('FR-CAL-029')]
    #[Requirement('FR-CAL-030')]
    public function test_by_resource_the_first_list_is_shown_per_room_and_piece_of_equipment(): void
    {
        $props = $this->month(['list' => 'all', 'by' => 'resource', 'rows' => 'all']);
        $toggles = $props['toggles'];
        self::assertIsArray($toggles);
        self::assertSame('resource', $toggles['by']);
        self::assertTrue($toggles['titles']);
        // Rooms by group and name, then equipment; an inactive room is offered for its bookings.
        self::assertSame([
            ['key' => "room:{$this->foyer}", 'kind' => 'room', 'name' => 'Foyer', 'group' => 'Zentrum', 'active' => true],
            ['key' => "room:{$this->saal}", 'kind' => 'room', 'name' => 'Saal', 'group' => 'Zentrum', 'active' => true],
            ['key' => "room:{$this->kapelle}", 'kind' => 'room', 'name' => 'Kapelle', 'group' => 'Kirche', 'active' => false],
            ['key' => "equipment:{$this->beamer}", 'kind' => 'equipment', 'name' => 'Beamer', 'group' => null, 'active' => true],
        ], $props['resources']);
        $rows = self::rows($props);
        self::assertSame(['Lager', 'Rorate', 'Silvester'], self::titles($rows[0]));
        // Only the first row's list is evaluated.
        self::assertNull(self::titles($rows[1]));
    }

    #[Requirement('FR-CAL-002')]
    public function test_a_month_at_the_edge_of_the_calendar_moves_within_it(): void
    {
        $props = $this->month(['date' => '2099-12-31']);
        self::assertSame(['previousYear' => '2098-12-01', 'previous' => '2099-11-01', 'next' => '2099-12-31', 'nextYear' => '2099-12-31'], $props['steps']);
        $before = $this->month(['date' => '1999-12-31']);
        self::assertTrue($before['moved']);
        self::assertSame(['year' => 2000, 'month' => 1], $before['month']);
    }
}
