<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Lists\ListCounts;
use App\Adapters\Http\Lists\ListsController;
use App\Adapters\Http\Lists\TrafficLightsController;
use App\Adapters\Http\Lists\TrafficLightViews;
use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The traffic lights in the catalogue, on the page of a list and in the bar of the header
 * (ADR-0083). It is 10 December 2026; two events have "Advent" in their title, one is a vesper.
 * Anna is signed in; Ben is another user.
 */
#[CoversClass(TrafficLightsController::class)]
#[CoversClass(TrafficLightViews::class)]
#[CoversClass(ListCounts::class)]
#[CoversClass(ListsController::class)]
#[CoversClass(HandleInertiaRequests::class)]
final class TrafficLightsTest extends TestCase
{
    use TenantDatabases;

    private const array DEFAULTS = [
        ['from' => 0, 'colour' => 'green', 'label' => 'Nothing open'],
        ['from' => 1, 'colour' => 'amber', 'label' => 'A few'],
        ['from' => 4, 'colour' => 'red', 'label' => 'Many'],
    ];

    private Authenticatable $anna;

    private Authenticatable $ben;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->anna = AccountFactory::new()->withTwoFactor()->create();
        $this->ben = AccountFactory::new()->withTwoFactor()->create();
        $anna = $this->anna->getAuthIdentifier();
        self::assertIsInt($anna);
        $this->app->make(Permissions::class)->replace($anna, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $this->actingAs($this->anna);
        $organizer = $this->app->make(People::class)->register('Otto', 'Muster', null);
        $event = ['kind' => 'event', 'organizer' => $organizer, 'status' => 'planned', 'parishes' => [$parish]];
        foreach ([
            [...$event, 'title' => 'Adventskonzert', 'start' => '2026-12-20T17:00', 'end' => '2026-12-20T19:30'],
            [...$event, 'title' => 'Adventsfenster', 'start' => '2026-12-21T17:00', 'end' => '2026-12-21T18:00'],
            [...$event, 'title' => 'Vesper', 'start' => '2026-12-22T17:00', 'end' => '2026-12-22T18:00'],
        ] as $form) {
            $this->post(route('bookings.store'), $form)->assertSessionHasNoErrors();
        }
    }

    /** A list of the events whose title contains the word, open to all users unless said otherwise. */
    private function saved(string $name, string $word, string $visibility = 'all_users'): int
    {
        $response = $this->post(route('lists.store'), $this->form($name, $word, $visibility))->assertSessionHasNoErrors();

        return (int) basename((string) $response->headers->get('Location'));
    }

    /** @return array<string, mixed> */
    private function form(string $name, string $word, string $visibility): array
    {
        return ['name' => $name, 'visibility' => $visibility, 'kinds' => ['event'], 'rows' => [['a' => 'title', 'o' => 'contains', 'l' => 'and', 'v' => [$word], 'r' => null]]];
    }

    /**
     * @param  list<array<string, mixed>>  $conditions
     * @return TestResponse<Response>
     */
    private function keep(int $list, array $conditions = self::DEFAULTS, bool $hideAtZero = false): TestResponse
    {
        return $this->from(route('lists.index'))->put(route('lists.light.update', ['list' => $list]), ['conditions' => $conditions, 'hide_at_zero' => $hideAtZero]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed> the properties of a page
     */
    private function props(string $route, array $query = []): array
    {
        $props = [];
        $this->get(route($route, $query))->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        /** @var array<string, mixed> $props */
        return $props;
    }

    /** @return ?array<string, mixed> the reader's light on the list as the catalogue shows it */
    private function inCatalogue(int $id): ?array
    {
        $groups = $this->props('lists.index')['groups'];
        self::assertIsArray($groups);
        foreach ($groups as $group) {
            self::assertIsArray($group);
            self::assertIsArray($group['lists']);
            foreach ($group['lists'] as $list) {
                self::assertIsArray($list);
                if ($list['id'] === $id) {
                    self::assertArrayHasKey('light', $list);

                    /** @var ?array<string, mixed> */
                    return $list['light'];
                }
            }
        }
        self::fail('The list is not in the catalogue.');
    }

    /** @return list<array<string, mixed>> the bar of the header, as any page carries it */
    private function bar(): array
    {
        $bar = $this->props('dashboard')['trafficLights'];
        self::assertIsArray($bar);

        /** @var list<array<string, mixed>> $bar */
        return $bar;
    }

    public function test_a_traffic_light_needs_a_session(): void
    {
        $advent = $this->saved('Advent', 'Advent');
        auth()->logout();

        $this->put(route('lists.light.update', ['list' => $advent]), ['conditions' => self::DEFAULTS])->assertRedirect(route('login'));
        $this->delete(route('lists.light.destroy', ['list' => $advent]))->assertRedirect(route('login'));
    }

    #[Requirement('FR-LST-038')]
    #[Requirement('FR-LST-066')]
    #[Requirement('FR-LST-071')]
    #[Requirement('FR-LST-073')]
    #[Requirement('FR-LST-075')]
    public function test_a_light_made_from_the_proposed_conditions_stands_in_the_catalogue_and_in_the_bar_of_its_owner_alone(): void
    {
        $advent = $this->saved('Advent', 'Advent');
        $vesper = $this->saved('Vesper', 'Vesper');
        $nothing = $this->saved('Nothing', 'Easter');

        // Without a light there is no bar and no indicator, and the dialog is given what a new light starts with.
        self::assertSame([], $this->bar());
        self::assertNull($this->inCatalogue($advent));
        $index = $this->props('lists.index');
        self::assertSame(self::DEFAULTS, $index['lightDefaults']);
        self::assertSame(['conditions' => 5, 'label' => 40, 'boundary' => 999_999], $index['lightLimits']);

        $this->keep($advent)->assertSessionHasNoErrors()->assertRedirect(route('lists.index'));
        $this->keep($nothing)->assertSessionHasNoErrors();

        // Two hits: the condition from 1 applies, up to 3; none: the one at 0.
        $amber = ['count' => 2, 'colour' => 'amber', 'label' => 'A few', 'from' => 1, 'until' => 3, 'shown' => true];
        $green = ['count' => 0, 'colour' => 'green', 'label' => 'Nothing open', 'from' => 0, 'until' => 0, 'shown' => true];
        self::assertSame(['conditions' => self::DEFAULTS, 'hideAtZero' => false, 'state' => $amber], $this->inCatalogue($advent));
        self::assertSame($green, $this->inCatalogue($nothing)['state'] ?? null);
        self::assertNull($this->inCatalogue($vesper));
        self::assertSame([
            ['list' => $advent, 'name' => 'Advent', 'available' => true, ...$amber],
            ['list' => $nothing, 'name' => 'Nothing', 'available' => true, ...$green],
        ], $this->bar());
        $shown = $this->props('lists.show', ['list' => $advent]);
        self::assertIsArray($shown['list']);
        self::assertSame(['conditions' => self::DEFAULTS, 'hideAtZero' => false, 'state' => $amber], $shown['list']['light']);
        self::assertSame(self::DEFAULTS, $shown['lightDefaults']);

        // Ben sees the lists, not Anna's lights, and his own light does not touch hers.
        $this->actingAs($this->ben);
        self::assertSame([], $this->bar());
        self::assertNull($this->inCatalogue($advent));
        $this->keep($advent, [['from' => 0, 'colour' => 'red', 'label' => 'Look']])->assertSessionHasNoErrors();
        self::assertSame([['list' => $advent, 'name' => 'Advent', 'available' => true, 'count' => 2, 'colour' => 'red', 'label' => 'Look', 'from' => 0, 'until' => null, 'shown' => true]], $this->bar());

        $this->actingAs($this->anna);
        self::assertSame($amber, $this->inCatalogue($advent)['state'] ?? null);

        // Removed, it is gone from both places.
        $this->from(route('lists.index'))->delete(route('lists.light.destroy', ['list' => $advent]))->assertRedirect(route('lists.index'));
        self::assertNull($this->inCatalogue($advent));
        self::assertSame([$nothing], array_column($this->bar(), 'list'));
    }

    #[Requirement('FR-LST-068')]
    #[Requirement('FR-LST-074')]
    public function test_a_hidden_condition_and_a_light_that_hides_at_zero_hits_stay_out_of_the_bar(): void
    {
        $advent = $this->saved('Advent', 'Advent');
        $nothing = $this->saved('Nothing', 'Easter');

        // The condition that applies has no colour: the catalogue reads its label, the bar leaves it out.
        $this->keep($advent, [['from' => 0, 'colour' => 'green', 'label' => 'Calm'], ['from' => 2, 'colour' => 'hidden', 'label' => 'As usual']])->assertSessionHasNoErrors();
        self::assertSame(['count' => 2, 'colour' => 'hidden', 'label' => 'As usual', 'from' => 2, 'until' => null, 'shown' => true], $this->inCatalogue($advent)['state'] ?? null);
        self::assertSame([], $this->bar());

        // Hiding at zero hits: not shown in the catalogue nor the bar, still kept and still read on the page of the list.
        $this->keep($nothing, self::DEFAULTS, true)->assertSessionHasNoErrors();
        $light = $this->inCatalogue($nothing);
        self::assertNotNull($light);
        self::assertTrue($light['hideAtZero']);
        self::assertIsArray($light['state']);
        self::assertFalse($light['state']['shown']);
        self::assertSame([], $this->bar());
        $shown = $this->props('lists.show', ['list' => $nothing]);
        self::assertIsArray($shown['list']);
        self::assertIsArray($shown['list']['light']);
        self::assertSame('Nothing open', $shown['list']['light']['state']['label']);

        // Switched off again, the light stands in the bar with the colour of its condition at zero.
        $this->keep($nothing)->assertSessionHasNoErrors();
        self::assertSame([['list' => $nothing, 'colour' => 'green']], array_map(static fn (array $light): array => ['list' => $light['list'], 'colour' => $light['colour']], $this->bar()));
    }

    #[Requirement('FR-LST-067')]
    #[Requirement('FR-LST-069')]
    #[Requirement('FR-LST-075')]
    public function test_a_light_that_does_not_hold_is_refused_in_words_and_nothing_is_kept(): void
    {
        $advent = $this->saved('Advent', 'Advent');
        $condition = static fn (int $from, string $label = 'Label', string $colour = 'green'): array => ['from' => $from, 'colour' => $colour, 'label' => $label];

        $this->keep($advent, array_map($condition, range(0, 5)))
            ->assertSessionHasErrors(['conditions' => 'A traffic light has at most 5 conditions.']);
        $this->keep($advent, [])->assertSessionHasErrors(['conditions' => 'A traffic light needs at least one condition.']);
        $this->keep($advent, [$condition(0), $condition(3), $condition(3)])
            ->assertSessionHasErrors(['conditions' => 'Conditions 2, 3 start at the same number of bookings. Give each its own.']);
        $this->keep($advent, [$condition(2), $condition(5)])
            ->assertSessionHasErrors(['conditions' => 'No condition applies from 0 to 1 bookings. Let one condition start at 0.']);
        $this->keep($advent, [$condition(0), $condition(1, ' '), $condition(-1), $condition(2, 'Label', 'blue')])->assertSessionHasErrors([
            'conditions.1' => 'Enter a label of at most 40 characters.',
            'conditions.2' => 'Enter a whole number from 0 to 999999.',
            'conditions.3' => 'Choose one of the four colours.',
        ]);
        $this->put(route('lists.light.update', ['list' => $advent]), ['conditions' => 'none'])->assertBadRequest();

        self::assertNull($this->inCatalogue($advent));
        self::assertSame([], $this->bar());

        // Five conditions are kept and come back as they were entered, in the order of their boundaries.
        $five = [$condition(0, 'None'), $condition(1, 'One', 'amber'), $condition(2, 'Two', 'red'), $condition(3, 'Three', 'hidden'), $condition(10, 'Ten', 'red')];
        $this->keep($advent, array_reverse($five))->assertSessionHasNoErrors();
        self::assertSame($five, $this->inCatalogue($advent)['conditions'] ?? null);
    }

    #[Requirement('FR-LST-066')]
    #[Requirement('FR-LST-072')]
    public function test_a_light_on_a_list_that_is_no_longer_seen_says_so_and_can_be_removed(): void
    {
        // A list that does not exist, and one of somebody else that is private, take no light.
        $this->keep(999_999)->assertNotFound();
        $this->actingAs($this->ben);
        $private = $this->saved('Mine', 'Advent', 'private');
        $shared = $this->saved('Shared', 'Advent');
        $this->actingAs($this->anna);
        $this->keep($private)->assertNotFound();
        $this->keep($shared)->assertSessionHasNoErrors();
        self::assertSame([$shared], array_column($this->bar(), 'list'));

        // Ben keeps the list to himself: Anna's light stays, without a name, a count or a colour.
        $this->actingAs($this->ben);
        $this->put(route('lists.update', ['list' => $shared]), $this->form('Shared', 'Advent', 'private'))->assertSessionHasNoErrors();
        $this->actingAs($this->anna);
        self::assertSame([['list' => $shared, 'name' => null, 'available' => false]], $this->bar());
        $this->get(route('lists.show', ['list' => $shared]))->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('lists/Unavailable')->where('light', $shared));
        // A list she has no light on gives nothing away.
        $this->get(route('lists.show', ['list' => $private]))->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('lists/Unavailable')->where('light', null));

        $this->from(route('lists.show', ['list' => $shared]))->delete(route('lists.light.destroy', ['list' => $shared]))->assertRedirect(route('lists.show', ['list' => $shared]));
        self::assertSame([], $this->bar());
        $this->get(route('lists.show', ['list' => $shared]))->assertNotFound()->assertInertia(fn (Assert $page) => $page->where('light', null));

        // A light goes with its list.
        $own = $this->saved('Own', 'Advent');
        $this->keep($own)->assertSessionHasNoErrors();
        $this->delete(route('lists.destroy', ['list' => $own]))->assertSessionHasNoErrors();
        self::assertSame([], $this->bar());
    }
}
