<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Calendar\CalendarController;
use App\Adapters\Http\Lists\ListsController;
use App\Adapters\Http\Lists\SearchController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\ReferenceTenant;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The response times of list results, calendar views and searches against a tenant generated at the
 * reference scale (NFR-PERF-001 to NFR-PERF-003, NFR-PERF-005, plan phase P3 step 8), measured from
 * request to the rendered properties of the page. The targets are the default assumptions of
 * OQ-146. Each page is asked for several times and the 95th percentile is held to its target.
 */
#[CoversClass(ListsController::class)]
#[CoversClass(CalendarController::class)]
#[CoversClass(SearchController::class)]
final class ListResponseTimeTest extends TestCase
{
    use TenantDatabases;

    private const int RUNS = 10;

    private const string TODAY = '2026-12-10';

    private ReferenceTenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable(self::TODAY.' 09:00:00 UTC')));
        $reader = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($reader->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        $this->actingAs($reader);
        $this->tenant = ReferenceTenant::build(self::TODAY, $reader->id);
        // About 70 saved lists, as the catalogue of the reference scale holds.
        for ($index = 0; $index < 69; $index++) {
            $this->post(route('lists.store'), ['name' => "Liste {$index}", 'visibility' => 'all_users', 'kinds' => ['event', 'rental'], 'rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['e']]]])->assertSessionHasNoErrors();
        }
    }

    /** @return array<string, mixed> the properties of a page */
    private function props(string $uri): array
    {
        $props = [];
        $this->get($uri)->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });

        /** @var array<string, mixed> $props */
        return $props;
    }

    /**
     * The 95th percentile of the time a page takes, in seconds, and its properties.
     *
     * @return array{float, array<string, mixed>}
     */
    private function timed(string $uri): array
    {
        $props = $this->props($uri);
        $seconds = [];
        for ($run = 0; $run < self::RUNS; $run++) {
            $started = hrtime(true);
            $this->props($uri);
            $seconds[] = (hrtime(true) - $started) / 1e9;
        }
        sort($seconds);

        return [$seconds[(int) ceil(0.95 * count($seconds)) - 1], $props];
    }

    /** @return array<string, mixed> */
    private static function found(array $props): array
    {
        self::assertIsArray($props['result'] ?? null);

        /** @var array<string, mixed> */
        return $props['result'];
    }

    #[Requirement('NFR-PERF-001')]
    #[Requirement('NFR-PERF-002')]
    #[Requirement('NFR-PERF-003')]
    #[Requirement('NFR-PERF-005')]
    #[Requirement('FR-CAL-063')]
    public function test_lists_calendars_and_searches_meet_their_targets_at_the_reference_scale(): void
    {
        self::assertSame(ReferenceTenant::BOOKINGS, DB::table('bookings')->count());
        $names = array_slice(array_keys($this->app->make(ListDefinitions::class)->columns()), 0, 20);
        $list = $this->post(route('lists.store'), ['name' => 'Alles', 'visibility' => 'all_users', 'kinds' => ['event', 'rental', 'blocked_period'], 'rows' => []])->assertSessionHasNoErrors();
        $id = (int) basename((string) $list->headers->get('Location'));
        // The largest column set, as the reader's own columns of the list (FR-LST-063).
        $this->put(route('lists.columns', ['list' => $id]), ['columns' => $names])->assertSessionHasNoErrors();

        // A page of 200 rows with 20 columns of a list over the whole history (NFR-PERF-002).
        [$seconds, $props] = $this->timed(route('lists.show', ['list' => $id, 'size' => '200', 'past' => '1']));
        $result = self::found($props);
        self::assertSame(ReferenceTenant::BOOKINGS, $result['total'] ?? null);
        self::assertCount(200, (array) ($result['bookings'] ?? []));
        self::assertCount(20, (array) ($result['columns'] ?? []));
        self::assertLessThan(1.5, $seconds, 'The 95th percentile of a list result page.');
        [$seconds] = $this->timed(route('lists.show', ['list' => $id, 'size' => '200', 'past' => '1', 'page' => '90']));
        self::assertLessThan(1.5, $seconds, 'The 95th percentile of a late page.');
        [$seconds] = $this->timed(route('lists.index'));
        self::assertLessThan(1.5, $seconds, 'The 95th percentile of the list catalogue.');

        // A month of about 200 bookings, a day across 40 rooms and a year as heat map (NFR-PERF-003).
        [$seconds, $props] = $this->timed(route('calendar.month', ['date' => '2027-01-15', 'list' => 'all']));
        self::assertIsArray($props['rows'] ?? null);
        $month = self::found((array) ($props['rows'][0] ?? []));
        self::assertGreaterThanOrEqual(180, count((array) ($month['bookings'] ?? [])), 'The month holds about 200 bookings.');
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of the month view.');
        // A changed toggle and colour rule update the view within the same budget (FR-CAL-063).
        [$seconds] = $this->timed(route('calendar.month', ['date' => '2027-01-15', 'list' => 'all', 'colour' => 'status', 'cancelled' => '1']));
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of the month view with changed toggles.');
        [$seconds, $props] = $this->timed(route('calendar.day', ['date' => '2027-01-15', 'list' => 'all']));
        self::assertGreaterThanOrEqual(40, count((array) ($props['columns'] ?? [])), 'The day view spans the 40 rooms.');
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of the day view by resource.');
        [$seconds] = $this->timed(route('calendar.year', ['date' => '2027-01-15', 'list' => 'all', 'mode' => 'heat']));
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of the year view as heat map.');
        [$seconds] = $this->timed(route('calendar.week', ['date' => '2027-01-15', 'list' => 'all']));
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of the week view.');

        // A search with several criteria over one year, one that finds nothing and one that finds
        // more than a page (NFR-PERF-005).
        $year = ['a' => 'start', 'o' => 'between', 'v' => ['2026-01-01', '2026-12-31']];
        $criteria = [
            $year,
            ['a' => 'title', 'o' => 'contains', 'v' => ['e']],
            ['a' => 'status', 'o' => 'is_one_of', 'v' => ['confirmed', 'planned']],
            ['a' => 'parishes', 'o' => 'contains_any_of', 'v' => array_slice($this->tenant->parishes, 0, 3)],
            ['a' => 'rooms', 'o' => 'contains_any_of', 'v' => array_slice($this->tenant->rooms, 0, 20)],
            ['a' => 'involved_persons', 'o' => 'contains_any_of', 'v' => array_slice($this->tenant->people, 0, 100)],
            ['a' => 'duration', 'o' => 'shorter_than', 'v' => ['150']],
            ['a' => 'full_text', 'o' => 'contains', 'v' => ['probe']],
        ];
        [$seconds, $props] = $this->timed(route('search.advanced', ['c' => $criteria, 'size' => '200', 'past' => '1']));
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of a search with many criteria.');
        [$seconds, $props] = $this->timed(route('search.advanced', ['c' => [$year, ['a' => 'title', 'o' => 'contains', 'v' => ['nirgends']]], 'past' => '1']));
        self::assertSame(0, self::found($props)['total'] ?? null);
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of a search that finds nothing.');
        [$seconds, $props] = $this->timed(route('search.advanced', ['c' => [$year], 'size' => '200', 'past' => '1']));
        self::assertGreaterThan(200, self::found($props)['total'] ?? 0);
        self::assertLessThan(2.0, $seconds, 'The 95th percentile of the first page of a large search.');
    }
}
