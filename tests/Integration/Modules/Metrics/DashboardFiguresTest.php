<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Metrics;

use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Metrics\Application\BookingTrends;
use App\Modules\Metrics\Application\Figures;
use App\Modules\Metrics\Contracts\BookingWeek;
use App\Modules\Metrics\Contracts\Dashboard;
use App\Modules\Metrics\Contracts\DashboardFigures;
use App\Modules\Metrics\Contracts\RoomUse;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Infrastructure\MetricsServiceProvider;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The figures and the trends of the dashboard against the bookings in the database (ADR-0108): the
 * days are the local days of the tenant. It is 10 December 2026 in the morning; the tenant lives in
 * Europe/Zurich, so 23:30 UTC is already the next day.
 */
#[CoversClass(Figures::class)]
#[CoversClass(BookingTrends::class)]
#[CoversClass(Dashboard::class)]
#[CoversClass(DashboardFigures::class)]
#[CoversClass(Trends::class)]
#[CoversClass(BookingWeek::class)]
#[CoversClass(RoomUse::class)]
#[CoversClass(MetricsServiceProvider::class)]
#[UsesClass(Clock::class)]
#[UsesClass(FrozenClock::class)]
final class DashboardFiguresTest extends TestCase
{
    use TenantDatabases;

    private ListReader $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $account = AccountFactory::new()->create();
        $this->reader = new ListReader($account->id, $account->person_id, false);
    }

    public function test_the_figures_of_the_bookings_count_what_comes_and_the_change_against_the_days_before(): void
    {
        $this->booking(['title' => 'Gottesdienst', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00']);
        $this->booking(['title' => 'Mittagsgebet', 'starts_at' => '2026-12-10 08:00:00', 'ends_at' => '2026-12-10 10:00:00']);
        $this->booking(['kind' => 'rental', 'status' => null, 'title' => 'Vermietung', 'starts_at' => '2026-12-11 08:00:00', 'ends_at' => '2026-12-11 10:00:00']);
        $this->booking(['kind' => 'blocked_period', 'status' => null, 'title' => 'Sperrzeit', 'starts_at' => '2026-12-12 08:00:00', 'ends_at' => '2026-12-12 10:00:00']);
        $this->booking(['title' => 'Abgesagt', 'starts_at' => '2026-12-08 08:00:00', 'ends_at' => '2026-12-08 10:00:00', 'status' => 'cancelled']);

        $figures = $this->dashboard()->figures($this->reader);

        self::assertSame(1, $figures->today->count);
        // The rental and the blocked period have no status; they come all the same.
        self::assertSame(3, $figures->upcoming[0]->starting->count);
        self::assertSame(2, $figures->upcoming[0]->change);
        self::assertSame(3, $figures->upcoming[1]->starting->count);
        self::assertSame(2, $figures->upcoming[1]->change);
    }

    public function test_the_weeks_count_the_bookings_by_the_local_day_they_start_on(): void
    {
        $this->booking(['title' => 'Gottesdienst', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00']);
        $this->booking(['title' => 'Mittagsgebet', 'starts_at' => '2026-12-10 08:00:00', 'ends_at' => '2026-12-10 10:00:00']);
        $this->booking(['kind' => 'rental', 'status' => null, 'title' => 'Vermietung', 'starts_at' => '2026-12-11 08:00:00', 'ends_at' => '2026-12-11 10:00:00']);
        $this->booking(['kind' => 'blocked_period', 'status' => null, 'title' => 'Sperrzeit', 'starts_at' => '2026-12-12 08:00:00', 'ends_at' => '2026-12-12 10:00:00']);
        // A cancelled event comes in no week.
        $this->booking(['title' => 'Abgesagt', 'starts_at' => '2026-12-08 08:00:00', 'ends_at' => '2026-12-08 10:00:00', 'status' => 'cancelled']);
        // 23:30 UTC is already the next day in Zurich: the Monday of the next week.
        $this->booking(['title' => 'Nachtprobe', 'starts_at' => '2026-12-13 23:30:00', 'ends_at' => '2026-12-13 23:59:00']);
        // 23:30 UTC of a Sunday is the Monday of the week before the current one.
        $this->booking(['title' => 'Spätprobe', 'starts_at' => '2026-11-29 23:30:00', 'ends_at' => '2026-11-29 23:59:00']);

        $weeks = $this->weeks($this->dashboard()->trends($this->reader));

        self::assertSame('2026-12-07', $weeks['2026-12-07']['first']);
        self::assertSame(2, $weeks['2026-12-07']['events']);
        self::assertSame(1, $weeks['2026-12-07']['rentals']);
        self::assertSame(1, $weeks['2026-12-07']['blocked_periods']);
        // The night of the Sunday is the Monday of the next week.
        self::assertSame(1, $weeks['2026-12-14']['events']);
        self::assertSame(0, $weeks['2026-12-14']['rentals']);
        // The night of the Sunday before is the Monday of the week before the current one.
        self::assertSame(1, $weeks['2026-11-30']['events']);
    }

    public function test_the_weeks_name_the_bookings_of_the_same_week_a_year_before(): void
    {
        $this->booking(['title' => 'Vorjahreskonzert', 'starts_at' => '2025-12-10 08:00:00', 'ends_at' => '2025-12-10 10:00:00']);
        $this->booking(['title' => 'Gottesdienst', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00']);

        $weeks = $this->weeks($this->dashboard()->trends($this->reader));

        self::assertSame(1, $weeks['2026-12-07']['last_year']);
        self::assertSame(0, $weeks['2026-12-14']['last_year']);
    }

    public function test_a_year_without_a_booking_leaves_the_year_before_unknown(): void
    {
        $this->booking(['title' => 'Gottesdienst', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00']);

        $trends = $this->dashboard()->trends($this->reader);

        foreach ($trends->weeks as $week) {
            self::assertNull($week->lastYear);
        }
    }

    public function test_the_days_of_the_week_count_the_events_and_the_rentals_of_the_weeks_before(): void
    {
        $this->booking(['title' => 'Spätprobe', 'starts_at' => '2026-11-29 23:30:00', 'ends_at' => '2026-11-29 23:59:00']);
        $this->booking(['kind' => 'rental', 'status' => null, 'title' => 'Vermietung', 'starts_at' => '2026-11-25 08:00:00', 'ends_at' => '2026-11-25 10:00:00']);
        // The blocked period of the same day counts for the week, not for the day of the week.
        $this->booking(['kind' => 'blocked_period', 'status' => null, 'title' => 'Sperrzeit', 'starts_at' => '2026-11-30 08:00:00', 'ends_at' => '2026-11-30 10:00:00']);
        // The current week is not among the weeks before it.
        $this->booking(['title' => 'Gottesdienst', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00']);

        $trends = $this->dashboard()->trends($this->reader);

        // The Monday of the late rehearsal and the Wednesday of the rental.
        self::assertSame([1 => 1, 2 => 0, 3 => 1, 4 => 0, 5 => 0, 6 => 0, 7 => 0], $trends->weekdays);
    }

    public function test_the_rooms_of_the_month_are_named_with_their_use(): void
    {
        [$saal, $chor] = $this->rooms('Saal', 'Chorraum');
        $this->booking(['title' => 'Gottesdienst', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00'], [$saal]);
        $this->booking(['title' => 'Mittagsgebet', 'starts_at' => '2026-12-10 08:00:00', 'ends_at' => '2026-12-10 10:00:00'], [$saal]);
        $this->booking(['title' => 'Chorprobe', 'starts_at' => '2026-12-11 08:00:00', 'ends_at' => '2026-12-11 10:00:00'], [$chor]);
        // The month before.
        $this->booking(['title' => 'Beicht', 'starts_at' => '2026-11-20 08:00:00', 'ends_at' => '2026-11-20 10:00:00'], [$saal]);

        $rooms = $this->dashboard()->trends($this->reader)->rooms;

        self::assertSame([[$saal, 2, 1], [$chor, 1, 0]], array_map(
            static fn (RoomUse $room): array => [$room->room, $room->thisMonth, $room->lastMonth],
            $rooms,
        ));
    }

    private function dashboard(): Dashboard
    {
        return $this->app->make(Dashboard::class);
    }

    /**
     * The weeks of the trends, by the day they start on.
     *
     * @return array<string, array{first: string, events: int, rentals: int, blocked_periods: int, last_year: int|null}>
     */
    private function weeks(Trends $trends): array
    {
        $weeks = [];
        foreach ($trends->weeks as $week) {
            $weeks[$week->first] = [
                'first' => $week->first,
                'events' => $week->bookings[BookingKind::Event->value],
                'rentals' => $week->bookings[BookingKind::Rental->value],
                'blocked_periods' => $week->bookings[BookingKind::BlockedPeriod->value],
                'last_year' => $week->lastYear,
            ];
        }

        return $weeks;
    }

    /**
     * A booking of the tenant, in the rooms given.
     *
     * @param  array<string, mixed>  $values
     * @param  list<int>  $rooms
     */
    private function booking(array $values, array $rooms = []): int
    {
        $booking = (int) DB::table('bookings')->insertGetId($values + [
            'kind' => 'event',
            'status' => 'confirmed',
            'created_by' => 999,
            'created_at' => '2026-11-01 08:00:00',
            'last_changed_by' => 999,
            'last_changed_at' => '2026-11-01 08:00:00',
        ]);
        foreach ($rooms as $room) {
            DB::table('booking_rooms')->insert(['booking_id' => $booking, 'room_id' => $room]);
        }

        return $booking;
    }

    /**
     * The rooms of the tenant, in the order of the names.
     *
     * @return list<int>
     */
    private function rooms(string ...$names): array
    {
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $rooms = [];
        foreach ($names as $name) {
            $room = $catalog->addRoom(new RoomDetails($building, $group, 'STM-'.strtoupper(substr($name, 0, 4)), $name));
            self::assertIsInt($room);
            $rooms[] = $room;
        }

        return $rooms;
    }
}
