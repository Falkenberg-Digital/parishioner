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
 * The year view of the calendar (ADR-0085 item 21): the bookings of the list over the twelve months
 * of one year, its mode, threshold and labels kept in the address.
 */
#[CoversClass(CalendarController::class)]
#[CoversClass(CalendarState::class)]
#[CoversClass(CalendarContent::class)]
final class YearViewTest extends TestCase
{
    use TenantDatabases;

    private Authenticatable $reader;

    protected function setUp(): void
    {
        parent::setUp();
        // It is Thursday, 10 December 2026.
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $martin = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($martin);
        $this->reader = AccountFactory::new()->withTwoFactor()->create();
        $id = $this->reader->getAuthIdentifier();
        self::assertIsInt($id);
        $this->app->make(Permissions::class)->replace($id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($this->reader);
        $anna = $this->app->make(People::class)->register('Anna', 'Muster', null);
        $event = ['kind' => 'event', 'organizer' => $anna, 'status' => 'planned', 'parishes' => [$martin]];
        foreach ([
            [...$event, 'title' => 'Rorate', 'start' => '2026-12-08T06:30', 'end' => '2026-12-08T07:30'],
            [...$event, 'title' => 'Lager', 'start' => '2026-11-28T15:00', 'end' => '2026-12-02T11:00'],
            [...$event, 'title' => 'Silvester', 'start' => '2025-12-31T20:00', 'end' => '2026-01-01T02:00'],
            [...$event, 'title' => 'Neujahr', 'start' => '2027-01-01T10:00', 'end' => '2027-01-01T11:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function year(array $query = []): array
    {
        $props = [];
        $this->get(route('calendar.year', $query))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('calendar/Year');
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    #[Requirement('FR-CAL-012')]
    #[Requirement('FR-CAL-015')]
    #[Requirement('FR-CAL-023')]
    public function test_the_year_view_shows_the_bookings_that_occupy_its_days(): void
    {
        $props = $this->year(['list' => 'all']);

        self::assertSame('year', $props['view']);
        self::assertSame(['week', 'month', 'day', 'year'], $props['views']);
        self::assertSame(2026, $props['year']);
        self::assertSame('2026-12-10', $props['date']);
        self::assertIsArray($props['days']);
        self::assertCount(365, $props['days']);
        self::assertSame('2026-01-01', $props['days'][0]);
        self::assertSame(['previous' => '2025-12-10', 'next' => '2027-12-10'], $props['steps']);
        $result = $props['result'];
        self::assertIsArray($result);
        self::assertIsArray($result['bookings']);
        // A booking that began in the year before is in; one in the next year is not.
        self::assertSame(['Silvester', 'Lager', 'Rorate'], array_map(static fn (mixed $booking): string => is_array($booking) && is_string($booking['title']) ? $booking['title'] : '', $result['bookings']));
        $toggles = $props['toggles'];
        self::assertIsArray($toggles);
        self::assertSame('calendar', $toggles['mode']);
        self::assertSame(3, $toggles['threshold']);
        self::assertFalse($toggles['labels']);
        self::assertSame(['offered' => [], 'shown' => [], 'rows' => []], $props['absences']);
    }

    #[Requirement('FR-CAL-003')]
    #[Requirement('FR-CAL-013')]
    #[Requirement('FR-CAL-014')]
    #[Requirement('FR-CAL-016')]
    public function test_the_mode_threshold_and_labels_are_kept_in_the_address(): void
    {
        $props = $this->year(['mode' => 'heat', 'threshold' => '5', 'labels' => '1', 'date' => '2026-03-01']);
        self::assertSame(['date' => '2026-03-01', 'labels' => '1', 'mode' => 'heat', 'threshold' => '5'], $props['state']);
        $toggles = $props['toggles'];
        self::assertIsArray($toggles);
        self::assertSame('heat', $toggles['mode']);
        self::assertSame(5, $toggles['threshold']);
        self::assertTrue($toggles['labels']);
        // The defaults are left out of the address.
        self::assertSame([], $this->year(['mode' => 'calendar', 'threshold' => '3', 'labels' => '0'])['state']);
        foreach ([['mode' => 'map'], ['threshold' => '0'], ['threshold' => '1000'], ['threshold' => '03'], ['threshold' => 'x'], ['labels' => 'yes']] as $query) {
            $this->get(route('calendar.year', $query))->assertBadRequest();
        }
        // The other views keep the year's parameters in their links.
        $this->get(route('calendar.week', ['mode' => 'heat', 'threshold' => '7']))->assertOk();
    }

    #[Requirement('FR-CAL-002')]
    #[Requirement('FR-CAL-023')]
    public function test_a_year_at_the_edge_of_the_calendar_moves_within_it(): void
    {
        $props = $this->year(['date' => '2099-06-01']);
        self::assertSame(['previous' => '2098-06-01', 'next' => '2099-12-31'], $props['steps']);
        $leap = $this->year(['date' => '2028-02-29']);
        self::assertSame(['previous' => '2027-02-28', 'next' => '2029-02-28'], $leap['steps']);
        self::assertIsArray($leap['days']);
        self::assertCount(366, $leap['days']);
    }
}
