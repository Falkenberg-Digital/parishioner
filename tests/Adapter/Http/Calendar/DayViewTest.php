<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Calendar;

use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Calendar\CalendarContent;
use App\Adapters\Http\Calendar\CalendarController;
use App\Adapters\Http\Calendar\CalendarResources;
use App\Adapters\Http\Calendar\CalendarState;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EquipmentDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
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
 * The day-by-resource view of the calendar (ADR-0085 item 20): one column per resource of a group,
 * the bookings of the list in them, their open conflicts, the time a new booking could not take,
 * and the free slot a new booking starts from.
 */
#[CoversClass(CalendarController::class)]
#[CoversClass(CalendarState::class)]
#[CoversClass(CalendarResources::class)]
#[CoversClass(CalendarContent::class)]
#[CoversClass(BookingsController::class)]
final class DayViewTest extends TestCase
{
    use TenantDatabases;

    private Authenticatable $reader;

    private int $zentrum;

    private int $kirche;

    private int $saal;

    private int $foyer;

    private int $kapelle;

    private int $beamer;

    /** @var array<string, int> */
    private array $ids = [];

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
        // The chapel needs a day after each booking.
        $kapelle = $catalog->addRoom(new RoomDetails($building, $kirche, 'STM-KAP', 'Kapelle', 0, 1));
        $beamer = $catalog->addEquipment(new EquipmentDetails('Beamer'));
        self::assertIsInt($saal);
        self::assertIsInt($foyer);
        self::assertIsInt($kapelle);
        self::assertIsInt($beamer);
        [$this->zentrum, $this->kirche, $this->saal, $this->foyer, $this->kapelle, $this->beamer] = [$zentrum, $kirche, $saal, $foyer, $kapelle, $beamer];
        // The hall blocks the foyer.
        self::assertIsInt($catalog->couple($saal, $foyer, null));

        $this->reader = AccountFactory::new()->withTwoFactor()->create();
        $id = $this->reader->getAuthIdentifier();
        self::assertIsInt($id);
        $this->app->make(Permissions::class)->replace($id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::MaintainResources)]);
        $this->actingAs($this->reader);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $reason = $this->app->make(BookingCatalogs::class)->entries(CatalogKind::BlockReason)[0]->id;
        $event = ['kind' => BookingKind::Event, 'organizer' => $anna, 'status' => EventStatus::Confirmed, 'parishes' => [$martin]];
        foreach ([
            'Konzert' => [...$event, 'start' => '2026-12-10 18:00', 'end' => '2026-12-10 20:00', 'rooms' => [$saal]],
            // A planned event over the concert is a soft conflict, saved after its confirmation.
            'Probe' => [...$event, 'start' => '2026-12-10 19:00', 'end' => '2026-12-10 21:00', 'rooms' => [$saal], 'status' => EventStatus::Planned],
            'Rorate' => [...$event, 'start' => '2026-12-10 06:30', 'end' => '2026-12-10 07:30', 'equipment' => [$beamer]],
            'Taufe' => [...$event, 'start' => '2026-12-09 10:00', 'end' => '2026-12-09 11:00', 'rooms' => [$kapelle]],
            'Umbau' => ['kind' => BookingKind::BlockedPeriod, 'start' => '2026-12-12 00:00', 'end' => '2026-12-13 00:00', 'rooms' => [$kapelle], 'blockReason' => $reason],
        ] as $title => $draft) {
            $this->ids[$title] = $this->booking(['title' => $title, ...$draft]);
        }
    }

    /** @param  array<string, mixed>  $draft */
    private function booking(array $draft): int
    {
        $bookings = $this->app->make(Bookings::class);
        $account = $this->reader->getAuthIdentifier();
        self::assertIsInt($account);
        $id = $bookings->create(new BookingDraft(...$draft), $account);
        if (! is_int($id)) {
            $id = $bookings->create(new BookingDraft(...[...$draft, 'confirmed' => array_map(static fn ($warning): string => $warning->key(), $id->warnings)]), $account);
        }
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function day(array $query = []): array
    {
        $props = [];
        $this->get(route('calendar.day', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('calendar/Day');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<string, array<string, mixed>>
     */
    private static function bookings(array $props): array
    {
        $result = $props['result'];
        self::assertIsArray($result);
        self::assertIsArray($result['bookings']);
        $byTitle = [];
        foreach ($result['bookings'] as $booking) {
            self::assertIsArray($booking);
            self::assertIsString($booking['title']);
            $byTitle[$booking['title']] = $booking;
        }

        /** @var array<string, array<string, mixed>> $byTitle */
        return $byTitle;
    }

    #[Requirement('FR-CAL-049')]
    #[Requirement('FR-CAL-050')]
    #[Requirement('FR-CAL-051')]
    #[Requirement('FR-CAL-053')]
    public function test_the_day_shows_one_column_per_room_of_the_first_group_with_the_bookings_and_their_conflicts(): void
    {
        $props = $this->day(['list' => 'all']);
        self::assertSame('day', $props['view']);
        self::assertSame(['week', 'month', 'day', 'year'], $props['views']);
        self::assertSame(['2026-12-10'], $props['days']);
        self::assertSame([['value' => (string) $this->zentrum, 'name' => 'Zentrum'], ['value' => (string) $this->kirche, 'name' => 'Kirche'], ['value' => 'equipment', 'name' => 'Equipment']], $props['groups']);
        self::assertSame(['value' => (string) $this->zentrum, 'available' => true], $props['group']);
        self::assertSame([
            ['key' => "room:{$this->saal}", 'kind' => 'room', 'id' => $this->saal, 'name' => 'Saal', 'active' => true],
            ['key' => "room:{$this->foyer}", 'kind' => 'room', 'id' => $this->foyer, 'name' => 'Foyer', 'active' => true],
        ], $props['columns']);
        $bookings = self::bookings($props);
        self::assertSame(['Rorate', 'Konzert', 'Probe'], array_keys($bookings));
        self::assertSame([$this->ids['Konzert'] => ['soft'], $this->ids['Probe'] => ['soft']], $props['conflicts']);
        // The hall is taken by the confirmed concert; the planned rehearsal holds no time. The foyer
        // is unavailable through the coupling.
        self::assertSame([
            "room:{$this->saal}" => [['booking' => $this->ids['Konzert'], 'type' => 'taken', 'from' => 1080, 'to' => 1200]],
            "room:{$this->foyer}" => [['booking' => $this->ids['Konzert'], 'type' => 'coupled', 'from' => 1080, 'to' => 1200]],
        ], $props['unavailable']);
        self::assertTrue($props['mayCreate']);
        self::assertSame(['group' => (string) $this->kirche], $this->day(['group' => (string) $this->kirche])['state']);
    }

    #[Requirement('FR-CAL-051')]
    #[Requirement('FR-CAL-053')]
    #[Requirement('FR-CAL-054')]
    public function test_the_equipment_group_a_buffer_and_a_blocked_period_with_its_reason(): void
    {
        $equipment = $this->day(['list' => 'all', 'group' => 'equipment']);
        self::assertSame([['key' => "equipment:{$this->beamer}", 'kind' => 'equipment', 'id' => $this->beamer, 'name' => 'Beamer', 'active' => true]], $equipment['columns']);
        self::assertSame(["equipment:{$this->beamer}" => [['booking' => $this->ids['Rorate'], 'type' => 'taken', 'from' => 390, 'to' => 450]]], $equipment['unavailable']);

        // The day after the baptism lies in the chapel's buffer: a tight turnaround, not a refusal.
        $chapel = $this->day(['list' => 'all', 'group' => (string) $this->kirche]);
        self::assertSame(["room:{$this->kapelle}" => [['booking' => $this->ids['Taufe'], 'type' => 'tight', 'from' => 0, 'to' => 1440]]], $chapel['unavailable']);
        $blocked = self::bookings($this->day(['list' => 'all', 'group' => (string) $this->kirche, 'date' => '2026-12-12']))['Umbau'];
        self::assertSame('blocked_period', $blocked['kind']);
        self::assertIsString($blocked['reason']);
        self::assertNotSame('', $blocked['reason']);
        self::assertNull(self::bookings($equipment)['Rorate']['reason']);
    }

    #[Requirement('FR-CAL-050')]
    #[Requirement('FR-CAL-056')]
    public function test_an_unknown_group_falls_back_to_the_first_and_the_day_moves_by_days_weeks_months_and_years(): void
    {
        self::assertSame(['value' => (string) $this->zentrum, 'available' => false], $this->day(['group' => '999999'])['group']);
        $this->get(route('calendar.day', ['group' => 'rooms']))->assertBadRequest();
        $this->get(route('calendar.day', ['group' => '0']))->assertBadRequest();

        self::assertSame([
            'previousYear' => '2026-01-31',
            'previousMonth' => '2026-12-31',
            'previousWeek' => '2027-01-24',
            'previous' => '2027-01-30',
            'next' => '2027-02-01',
            'nextWeek' => '2027-02-07',
            'nextMonth' => '2027-02-28',
            'nextYear' => '2028-01-31',
        ], $this->day(['date' => '2027-01-31'])['steps']);
        self::assertSame('2026-12-10', $this->day()['date']);
    }

    #[Requirement('FR-CAL-052')]
    public function test_cancelled_bookings_are_shown_only_when_the_shared_setting_asks(): void
    {
        $parish = $this->app->make(Parishes::class)->all()[0]->id;
        $organizer = $this->app->make(People::class)->register('Beat', 'Beispiel', null);
        $this->booking(['title' => 'Abgesagt', 'kind' => BookingKind::Event, 'start' => '2026-12-10 14:00', 'end' => '2026-12-10 15:00', 'rooms' => [$this->foyer], 'status' => EventStatus::Cancelled, 'parishes' => [$parish], 'organizer' => $organizer]);
        $titles = static function (array $props): array {
            self::assertIsArray($props['result']);
            self::assertIsArray($props['result']['bookings']);

            return array_map(static fn (mixed $booking): mixed => is_array($booking) ? $booking['title'] : null, $props['result']['bookings']);
        };
        self::assertNotContains('Abgesagt', $titles($this->day(['list' => 'all'])));
        $shown = $this->day(['list' => 'all', 'cancelled' => '1']);
        self::assertContains('Abgesagt', $titles($shown));
        self::assertIsArray($shown['result']);
        self::assertIsArray($shown['result']['bookings']);
        $cancelled = array_values(array_filter($shown['result']['bookings'], static fn (mixed $booking): bool => is_array($booking) && $booking['title'] === 'Abgesagt'))[0];
        self::assertIsArray($cancelled);
        // The block says it is cancelled as text: its status, shown with its label in the grid.
        self::assertSame([true, 'cancelled'], [$cancelled['cancelled'], $cancelled['status']]);
        self::assertSame(['cancelled' => '1', 'list' => 'all'], $shown['state']);
    }

    #[Requirement('FR-CAL-054')]
    public function test_a_new_booking_starts_from_a_free_slot_and_a_reader_without_the_permission_may_not(): void
    {
        $this->get(route('bookings.create', ['start' => '2026-12-10T08:00', 'end' => '2026-12-10T08:30', 'room' => (string) $this->foyer]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('slot', ['start' => '2026-12-10T08:00', 'end' => '2026-12-10T08:30', 'rooms' => [$this->foyer], 'equipment' => []]));
        $this->get(route('bookings.create', ['start' => '2026-12-10T08:00', 'end' => 'later', 'equipment' => (string) $this->beamer, 'room' => 'x']))
            ->assertInertia(fn (Assert $page) => $page->where('slot', ['start' => '2026-12-10T08:00', 'end' => '', 'rooms' => [], 'equipment' => [$this->beamer]]));
        $this->get(route('bookings.create', ['start' => 'tomorrow']))->assertInertia(fn (Assert $page) => $page->where('slot', null));

        $reader = AccountFactory::new()->withTwoFactor()->create();
        $this->actingAs($reader);
        self::assertFalse($this->day()['mayCreate']);
    }
}
