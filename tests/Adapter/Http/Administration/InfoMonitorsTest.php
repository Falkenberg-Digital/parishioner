<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\InfoMonitorsController;
use App\Adapters\Interfaces\InfoMonitor\InfoMonitorController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Application\InfoMonitorKeeping;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Info monitors (ADR-0101). It is 10 December 2026, 9 o'clock. Ada administers the tenant, Anna
 * creates bookings; the list "Konzerte" holds the bookings whose title has "Konzert".
 */
#[CoversClass(InfoMonitorsController::class)]
#[CoversClass(InfoMonitorController::class)]
#[CoversClass(InfoMonitorKeeping::class)]
final class InfoMonitorsTest extends TestCase
{
    use TenantDatabases;

    private Account $anna;

    private Account $ada;

    private int $list;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 08:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $otto = $this->app->make(People::class)->register('Otto', 'Muster', 'otto@example.ch');
        $this->anna = AccountFactory::new()->withTwoFactor()->create();
        $this->ada = AccountFactory::new()->withTwoFactor()->create();
        $permissions = $this->app->make(Permissions::class);
        $permissions->replace($this->anna->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $permissions->replace($this->ada->id, [new Grant(Permission::AdministerTenant)]);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));

        $this->actingAs($this->anna);
        $event = ['kind' => 'event', 'status' => 'planned', 'organizer' => $otto, 'parishes' => [$parish], 'internal_remarks' => 'Schlüssel beim Sakristan'];
        foreach ([
            ['title' => 'Adventskonzert', 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30', 'rooms' => [$saal]],
            // Under way now: it has not ended.
            ['title' => 'Orgelkonzert am Morgen', 'start' => '2026-12-10T08:30', 'end' => '2026-12-10T10:00'],
            // Over: it is not shown.
            ['title' => 'Konzert gestern', 'start' => '2026-12-09T17:00', 'end' => '2026-12-09T18:00'],
            // Not in the list.
            ['title' => 'Vesper', 'start' => '2026-12-11T18:00', 'end' => '2026-12-11T19:00'],
        ] as $form) {
            $this->post(route('bookings.store'), [...$event, ...$form])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->ada);
        $saved = $this->post(route('lists.store'), ['name' => 'Konzerte', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['onzert']]]])->assertSessionHasNoErrors();
        $this->list = (int) basename((string) $saved->headers->get('Location'));
    }

    /** Issues the address of the list as the signed-in administrator and returns it. */
    private function issued(): string
    {
        $url = '';
        $this->post(route('admin.info-monitors.store'), ['list' => $this->list])->assertOk()->assertInertia(function (Assert $page) use (&$url): void {
            $page->component('admin/InfoMonitors')->where('issued.name', 'Konzerte');
            $url = $page->toArray()['props']['issued']['url'] ?? '';
        });
        self::assertIsString($url);
        self::assertStringStartsWith(route('monitor.show', ['token' => 'pt_']), $url);

        return $url;
    }

    #[Requirement('FR-PUB-059')]
    #[Requirement('FR-LST-065')]
    public function test_the_address_shows_the_bookings_of_its_list_that_have_not_ended_without_a_session(): void
    {
        $url = $this->issued();
        auth()->logout();

        $this->get($url)->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $page) => $page->component('monitor/Monitor')
                ->has('bookings', 2)
                ->where('bookings.0.title', 'Orgelkonzert am Morgen')
                ->where('bookings.1.title', 'Adventskonzert')
                ->where('bookings.1.rooms', ['Saal'])
                ->where('bookings.1.organizer', null)
                ->missing('bookings.0.id')
                ->missing('bookings.0.internalRemarks'));
        self::assertStringContainsString('no-store', (string) $this->get($url)->headers->get('Cache-Control'));
    }

    #[Requirement('FR-PUB-059')]
    public function test_the_administrator_sees_the_addresses_and_a_new_address_ends_the_previous_one(): void
    {
        $first = $this->issued();
        $second = $this->issued();

        $this->get(route('admin.info-monitors.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/InfoMonitors')
            ->has('addresses', 1)
            ->where('addresses.0.list', $this->list)
            ->where('addresses.0.name', 'Konzerte')
            ->where('addresses.0.works', true)
            ->where('lists', fn ($lists): bool => collect($lists)->contains(fn (array $entry): bool => $entry === ['id' => $this->list, 'name' => 'Konzerte']))
            ->where('issued', null));
        auth()->logout();
        $this->get($first)->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('monitor/Unavailable')->missing('bookings'));
        $this->get($second)->assertOk();
    }

    #[Requirement('FR-PUB-059')]
    public function test_a_revoked_address_and_an_unknown_one_open_nothing(): void
    {
        $url = $this->issued();
        $this->delete(route('admin.info-monitors.destroy', ['list' => $this->list]))->assertRedirect(route('admin.info-monitors.index'));
        $this->get(route('admin.info-monitors.index'))->assertInertia(fn (Assert $page) => $page->has('addresses', 0));
        auth()->logout();

        $this->get($url)->assertNotFound();
        $this->get(route('monitor.show', ['token' => 'pt_unknown']))->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('monitor/Unavailable'));
    }

    #[Requirement('FR-PUB-059')]
    public function test_only_an_administrator_issues_an_address_and_only_for_a_list_that_exists(): void
    {
        $this->post(route('admin.info-monitors.store'), ['list' => 999_999])->assertSessionHasErrors('list');

        $this->actingAs($this->anna);
        $this->get(route('admin.info-monitors.index'))->assertForbidden();
        $this->post(route('admin.info-monitors.store'), ['list' => $this->list])->assertForbidden();
    }

    #[Requirement('FR-PUB-059')]
    public function test_an_archived_list_opens_nothing(): void
    {
        $url = $this->issued();
        $this->post(route('lists.state', ['list' => $this->list]), ['archived' => true])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get($url)->assertNotFound();
    }
}
