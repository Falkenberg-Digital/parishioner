<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Lists\CriteriaForm;
use App\Adapters\Http\Lists\FavouriteLists;
use App\Adapters\Http\Lists\ListNames;
use App\Adapters\Http\Lists\ListReaders;
use App\Adapters\Http\Lists\ListResults;
use App\Adapters\Http\Lists\ListsController;
use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\People\Contracts\People;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\ResultCells;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The list catalogue, a list and its editor (ADR-0079). It is 10 December 2026. Anna and Ben are
 * users, Ada administers the tenant; Anna is signed in.
 */
#[CoversClass(ListsController::class)]
#[CoversClass(ListNames::class)]
#[CoversClass(ListReaders::class)]
#[CoversClass(ListResults::class)]
#[CoversClass(CriteriaForm::class)]
#[CoversClass(FavouriteLists::class)]
#[CoversClass(HandleInertiaRequests::class)]
final class ListsTest extends TestCase
{
    use ResultCells;
    use TenantDatabases;

    private const array ADVENT = ['a' => 'title', 'o' => 'contains', 'l' => 'and', 'v' => ['Advent'], 'r' => null];

    private Authenticatable $anna;

    private Authenticatable $ben;

    private Authenticatable $ada;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $permissions = $this->app->make(Permissions::class);
        $this->anna = AccountFactory::new()->withTwoFactor()->create();
        $this->ben = AccountFactory::new()->withTwoFactor()->create();
        $this->ada = AccountFactory::new()->withTwoFactor()->create();
        $permissions->replace($this->id($this->anna), [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $permissions->replace($this->id($this->ada), [new Grant(Permission::AdministerTenant)]);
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

    private function id(Authenticatable $account): int
    {
        $id = $account->getAuthIdentifier();
        self::assertIsInt($id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $more
     * @return TestResponse<Response>
     */
    private function save(string $name, array $more = []): TestResponse
    {
        return $this->post(route('lists.store'), ['name' => $name, 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT], ...$more]);
    }

    /** @param  array<string, mixed>  $more */
    private function saved(string $name, array $more = []): int
    {
        $response = $this->save($name, $more)->assertSessionHasNoErrors();
        $id = (int) basename((string) $response->headers->get('Location'));
        $response->assertRedirect(route('lists.show', ['list' => $id]));

        return $id;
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

    /** @return array<string, array<string, mixed>> the lists of the catalogue by name */
    private function catalogue(): array
    {
        $lists = [];
        $groups = $this->props('lists.index')['groups'];
        self::assertIsArray($groups);
        foreach ($groups as $group) {
            self::assertIsArray($group);
            self::assertIsArray($group['lists']);
            foreach ($group['lists'] as $list) {
                self::assertIsArray($list);
                self::assertIsString($list['name']);
                $lists[$list['name']] = [...$list, 'group' => $group['name']];
            }
        }

        /** @var array<string, array<string, mixed>> $lists */
        return $lists;
    }

    private function unavailable(string $uri): void
    {
        $this->get($uri)->assertNotFound()->assertInertia(fn (Assert $page) => $page->component('lists/Unavailable'));
    }

    public function test_the_lists_need_a_session(): void
    {
        auth()->logout();

        $this->get(route('lists.index'))->assertRedirect(route('login'));
        $this->post(route('lists.store'), [])->assertRedirect(route('login'));
    }

    #[Requirement('FR-LST-022')]
    #[Requirement('FR-LST-028')]
    #[Requirement('FR-LST-029')]
    #[Requirement('FR-LST-030')]
    #[Requirement('FR-LST-032')]
    public function test_the_catalogue_shows_the_built_in_lists_with_their_hits(): void
    {
        $this->get(route('lists.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('lists/Lists')
            // Without a main list of their own the views use "everything current", and the page says so.
            ->where('fallback', __('lists.builtin.everything_current'))
            ->where('administers', false));
        $lists = $this->catalogue();

        self::assertSame(
            ['Everything current', 'Current events', 'Current rentals', 'Current blocked periods', 'My bookings', 'Current bookings: St. Martin'],
            array_keys($lists),
        );
        $everything = $lists['Everything current'];
        self::assertSame(3, $everything['count']);
        self::assertSame(0, $lists['Current rentals']['count']);
        self::assertSame(3, $lists['Current bookings: St. Martin']['count']);
        self::assertSame(__('list_groups.default.other'), $everything['group']);
        self::assertTrue($everything['builtIn']);
        self::assertFalse($everything['changeable']);
        self::assertNull($everything['owner']);
        self::assertNull($everything['changed']);
        self::assertSame(['event', 'rental', 'blocked_period'], $everything['kinds']);
        self::assertFalse($everything['favourite']);
        self::assertFalse($everything['main']);
    }

    #[Requirement('FR-LST-001')]
    #[Requirement('FR-LST-019')]
    #[Requirement('FR-LST-026')]
    #[Requirement('FR-LST-032')]
    public function test_a_list_made_in_the_editor_is_saved_and_shown_with_its_result(): void
    {
        $this->get(route('lists.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('lists/ListForm')
            ->where('list.id', null)
            ->where('list.name', __('lists.new.name'))
            ->where('list.visibility', 'all_users')
            ->where('list.kinds', ['event', 'rental', 'blocked_period'])
            ->where('list.rows', [])
            ->where('visibilities', ['all_users', 'private'])
            ->where('accounts', [])
            ->where('limits', ['name' => 100, 'description' => 200, 'columns' => 20, 'label' => 60, 'sorts' => 3])
            ->where('list.columns.0', ['a' => 'start', 'label' => '', 'width' => ''])
            ->where('list.sort', [['a' => 'start', 'd' => 'asc']])
            ->where('columns.0', ['name' => 'start', 'label' => __('criteria.attribute.start'), 'sortable' => true])
            ->has('criteria')
            ->has('choices.person'));
        $group = $this->app->make(ListGroups::class)->groups()[0];

        $id = $this->saved('  Advent  ', ['description' => 'Everything in Advent', 'group' => $group->id]);

        $this->get(route('lists.show', ['list' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('lists/List')
            ->where('list.name', 'Advent')
            ->where('list.description', 'Everything in Advent')
            ->where('list.visibility', 'all_users')
            ->where('list.builtIn', false)
            ->where('list.changeable', true)
            ->where('list.readable', true)
            ->where('list.kinds', ['event'])
            ->where('list.rows', [self::ADVENT])
            ->where('list.favourite', false)
            ->where('list.main', false)
            ->where('problems', [])
            ->where('view.page', 1)
            ->where('view.size', 50)
            // A saved list leaves out what has ended until it is asked for (ADR-0080 item 6).
            ->where('view.past', false)
            ->where('view.pastDefault', false)
            ->where('result.total', 2));
        self::assertSame(['Adventskonzert', 'Adventsfenster'], self::titlesOf($this->props('lists.show', ['list' => $id])['result']));
        // The result comes in pages, as that of a search.
        $second = $this->props('lists.show', ['list' => $id, 'page' => 2, 'size' => 25]);
        self::assertIsArray($second['view']);
        self::assertSame([2, 25], [$second['view']['page'], $second['view']['size']]);
        self::assertIsArray($second['result']);
        self::assertSame(1, $second['result']['page']);

        $advent = $this->catalogue()['Advent'];
        self::assertSame(2, $advent['count']);
        self::assertSame('Everything in Advent', $advent['description']);
        self::assertSame(['event'], $advent['kinds']);
        self::assertIsInt($advent['changed']);
        self::assertIsString($advent['owner']);
        self::assertIsString($advent['group']);
        self::assertNotSame(__('list_groups.default.other'), $advent['group']);

        // Every signed-in account sees it, and only its owner or an administrator may change it.
        $this->actingAs($this->ben);
        self::assertFalse($this->catalogue()['Advent']['changeable']);
        $this->unavailable(route('lists.edit', ['list' => $id]));
        $this->put(route('lists.update', ['list' => $id]), ['name' => 'Mine now', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT]])
            ->assertSessionHasErrors(['visibility' => __('lists.problem.not_allowed')]);
    }

    #[Requirement('FR-SRC-009')]
    #[Requirement('FR-LST-020')]
    #[Requirement('FR-ADM-008')]
    public function test_a_search_is_saved_as_a_private_list(): void
    {
        $query = ['kinds' => 'event', 'c' => [['a' => 'title', 'o' => 'contains', 'v' => ['Advent']], ['a' => 'status', 'o' => 'is_one_of', 'l' => 'or', 'v' => ['planned']]]];

        $this->get(route('lists.create', $query))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('lists/ListForm')
            ->where('list.name', __('lists.new.from_search'))
            // A list saved from a search starts private.
            ->where('list.visibility', 'private')
            ->where('list.kinds', ['event'])
            ->where('list.rows.0', self::ADVENT)
            ->where('list.rows.1', ['a' => 'status', 'o' => 'is_one_of', 'l' => 'or', 'v' => ['planned'], 'r' => null]));

        $id = $this->saved('Search', ['visibility' => 'private']);
        self::assertSame('private', $this->catalogue()['Search']['visibility']);

        // Nobody else sees a private list, an administrator neither; its address says what a missing list says.
        foreach ([$this->ben, $this->ada] as $other) {
            $this->actingAs($other);
            self::assertArrayNotHasKey('Search', $this->catalogue());
            $this->unavailable(route('lists.show', ['list' => $id]));
            $this->unavailable(route('lists.edit', ['list' => $id]));
            $this->put(route('lists.update', ['list' => $id]), ['name' => 'Search', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT]])->assertNotFound();
            $this->delete(route('lists.destroy', ['list' => $id]))->assertNotFound();
            $this->post(route('lists.mark', ['list' => $id]), ['favourite' => true])->assertNotFound();
            $this->post(route('lists.state', ['list' => $id]), ['archived' => true])->assertNotFound();
            $this->post(route('lists.duplicate', ['list' => $id]))->assertNotFound();
        }
        $this->unavailable(route('lists.show', ['list' => 999_999]));
    }

    #[Requirement('FR-LST-005')]
    #[Requirement('FR-LST-010')]
    #[Requirement('FR-LST-024')]
    public function test_saving_refuses_what_does_not_hold_and_names_the_field_or_the_row(): void
    {
        $this->saved('Advent');

        $this->save(' advent ')->assertSessionHasErrors(['name' => __('lists.problem.name_taken')]);
        $this->save(__('lists.builtin.my_bookings'))->assertSessionHasErrors(['name' => __('lists.problem.name_taken')]);
        $this->save(str_repeat('n', 101))->assertSessionHasErrors(['name' => __('lists.problem.invalid_name')]);
        $this->save('Long', ['description' => str_repeat('d', 201)])->assertSessionHasErrors(['description' => __('lists.problem.invalid_description')]);
        $this->save('Filed', ['group' => 999_999])->assertSessionHasErrors(['group' => __('lists.problem.unknown_group')]);
        $this->save('Hidden', ['visibility' => 'administrators_only'])->assertSessionHasErrors(['visibility' => __('lists.problem.not_allowed')]);
        $this->save('Odd', ['visibility' => 'everybody'])->assertSessionHasErrors('visibility');
        $this->post(route('lists.store'), ['visibility' => 'all_users'])->assertSessionHasErrors('name');

        // The status belongs to events only: the row is refused and the kinds it misses are named.
        $status = ['a' => 'status', 'o' => 'is_one_of', 'v' => ['planned']];
        $this->save('Mixed', ['kinds' => ['event', 'rental', 'blocked_period'], 'rows' => [self::ADVENT, $status]])->assertSessionHasErrors([
            'definition' => __('lists.problem.definition'),
            'rows.1' => __('lists.fault.not_applicable', ['kinds' => __('bookings.kind.rental').', '.__('bookings.kind.blocked_period')]),
        ]);
        $this->save('No kind', ['kinds' => ['']])->assertSessionHasErrors(['kinds' => __('search.fault.no_kind')]);
        $this->save('No value', ['rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['']]]])->assertSessionHasErrors(['rows.0' => __('search.fault.value_count')]);
        $this->save('Unknown', ['rows' => [['a' => 'shoe_size', 'o' => 'equals', 'v' => ['42']]]])->assertSessionHasErrors(['definition', 'rows.0']);

        // All four linkages are saved, a priority group among them.
        $id = $this->saved('Grouped', ['rows' => [self::ADVENT, ['a' => 'title', 'o' => 'contains', 'l' => 'prioritised_or', 'v' => ['Vesper']], ['a' => 'status', 'o' => 'is_one_of', 'l' => 'prioritised_and', 'v' => ['planned']]]]);
        $shown = $this->props('lists.show', ['list' => $id]);
        self::assertIsArray($shown['list']);
        self::assertSame(['and', 'prioritised_or', 'prioritised_and'], array_column($shown['list']['rows'], 'l'));
        self::assertIsArray($shown['result']);
        self::assertSame(3, $shown['result']['total']);
        self::assertSame(['Advent', 'Grouped'], array_values(array_diff(array_keys($this->catalogue()), array_keys(array_filter($this->catalogue(), static fn (array $list): bool => $list['builtIn'] === true)))));
    }

    #[Requirement('NFR-PERF-017')]
    public function test_a_changed_booking_is_in_the_result_and_the_hit_count_at_once(): void
    {
        $id = $this->saved('Advent');
        $total = fn (): mixed => $this->props('lists.show', ['list' => $id])['result']['total'] ?? null;
        self::assertSame([2, 2], [$this->catalogue()['Advent']['count'], $total()]);

        $organizer = $this->app->make(People::class)->register('Olga', 'Muster', null);
        $parish = $this->app->make(Parishes::class)->all()[0]->id;
        $this->post(route('bookings.store'), ['kind' => 'event', 'organizer' => $organizer, 'status' => 'planned', 'parishes' => [$parish], 'title' => 'Adventssingen', 'start' => '2026-12-23T17:00', 'end' => '2026-12-23T18:00'])->assertSessionHasNoErrors();
        // The next request after the save counts it: results and hit counts are not cached.
        self::assertSame([3, 3], [$this->catalogue()['Advent']['count'], $total()]);

        $booking = DB::table('bookings')->where('title', 'Adventssingen')->value('id');
        self::assertIsInt($booking);
        $this->app->make(Permissions::class)->replace($this->id($this->anna), [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings), new Grant(Permission::DeleteBookings)]);
        $this->delete(route('bookings.destroy', ['booking' => $booking]), ['confirm' => '1'])->assertSessionHasNoErrors()->assertRedirect(route('bookings.index'));
        self::assertSame([2, 2], [$this->catalogue()['Advent']['count'], $total()]);
    }

    #[Requirement('FR-LST-024')]
    #[Requirement('FR-LST-027')]
    #[Requirement('FR-ADM-008')]
    public function test_the_owner_changes_a_list_and_only_an_administrator_moves_it(): void
    {
        $id = $this->saved('Advent');
        $this->get(route('lists.edit', ['list' => $id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('lists/ListForm')
            ->where('list.id', $id)
            ->where('list.name', 'Advent')
            ->where('list.original', 'Advent')
            ->where('list.owner', $this->id($this->anna))
            ->where('list.rows', [self::ADVENT])
            ->where('accounts', []));

        $this->put(route('lists.update', ['list' => $id]), [
            'name' => 'Advent season',
            'description' => 'Changed',
            'visibility' => 'all_users',
            'kinds' => ['event'],
            'rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['Vesper']]],
            // Somebody who does not administer the tenant cannot hand a list over.
            'owner' => $this->id($this->ben),
        ])->assertSessionHasNoErrors()->assertRedirect(route('lists.show', ['list' => $id]))->assertInertiaFlash('toast.message', __('lists.saved'));

        $edited = $this->props('lists.edit', ['list' => $id]);
        self::assertIsArray($edited['list']);
        self::assertSame('Advent season', $edited['list']['name']);
        self::assertSame('Changed', $edited['list']['description']);
        self::assertSame($this->id($this->anna), $edited['list']['owner']);
        $shown = $this->props('lists.show', ['list' => $id]);
        self::assertIsArray($shown['result']);
        self::assertSame(1, $shown['result']['total']);

        // An administrator sees who may take the list and moves it; the new owner may then change it.
        $this->actingAs($this->ada);
        $offered = $this->props('lists.edit', ['list' => $id]);
        self::assertIsArray($offered['accounts']);
        self::assertContains($this->id($this->ben), array_column($offered['accounts'], 'id'));
        self::assertSame(['all_users', 'administrators_only'], $offered['visibilities']);
        $this->put(route('lists.update', ['list' => $id]), ['name' => 'Advent season', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT], 'owner' => $this->id($this->ben)])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->ben);
        self::assertTrue($this->catalogue()['Advent season']['changeable']);
        $this->actingAs($this->anna);
        self::assertFalse($this->catalogue()['Advent season']['changeable']);

        // Who makes a list private that is theirs no longer lands on a page of it when it was moved away.
        $this->actingAs($this->ben);
        $this->put(route('lists.update', ['list' => $id]), ['name' => 'Advent season', 'visibility' => 'private', 'kinds' => ['event'], 'rows' => [self::ADVENT]])
            ->assertRedirect(route('lists.show', ['list' => $id]));
        // An optional name per language is shown to who reads that language, or none of their own (ADR-0062).
        $this->put(route('lists.update', ['list' => $id]), ['name' => 'Advent season', 'visibility' => 'private', 'kinds' => ['event'], 'rows' => [self::ADVENT], 'translations' => ['de' => 'Adventszeit']])
            ->assertSessionHasNoErrors();
        $this->get(route('lists.edit', ['list' => $id]))->assertInertia(fn (Assert $page) => $page
            ->where('list.name', 'Adventszeit')
            ->where('list.original', 'Advent season')
            ->where('list.translations.de.text', 'Adventszeit'));
        self::assertArrayHasKey('Adventszeit', $this->catalogue());
        $this->put(route('lists.update', ['list' => 999_999]), ['name' => 'Nothing', 'visibility' => 'private', 'kinds' => ['event'], 'rows' => [self::ADVENT]])->assertNotFound();
    }

    #[Requirement('FR-LST-021')]
    #[Requirement('FR-LST-022')]
    #[Requirement('FR-LST-036')]
    public function test_a_user_marks_favourites_and_one_main_list_for_themselves(): void
    {
        $advent = $this->saved('Advent');
        $vesper = $this->saved('Vesper');

        $this->from(route('lists.index'))->post(route('lists.mark', ['list' => $advent]), ['favourite' => true, 'main' => true])->assertRedirect(route('lists.index'));
        $this->post(route('lists.mark', ['list' => $vesper]), ['favourite' => true]);

        // The favourites stand in the navigation of every page, by name.
        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page
            ->where('favourites', [['id' => $advent, 'name' => 'Advent'], ['id' => $vesper, 'name' => 'Vesper']])
            ->where('fallback', null));
        $lists = $this->catalogue();
        self::assertTrue($lists['Advent']['favourite']);
        self::assertTrue($lists['Advent']['main']);
        self::assertFalse($lists['Vesper']['main']);
        $this->get(route('lists.show', ['list' => $advent]))->assertInertia(fn (Assert $page) => $page->where('list.favourite', true)->where('list.main', true));

        // Nobody else's navigation changes.
        $this->actingAs($this->ben);
        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page->where('favourites', []));
        self::assertFalse($this->catalogue()['Advent']['favourite']);

        // Another main list replaces the first; taking back a list that is not the main list changes nothing.
        $this->actingAs($this->anna);
        $this->post(route('lists.mark', ['list' => $vesper]), ['main' => true]);
        $this->post(route('lists.mark', ['list' => $advent]), ['main' => false, 'favourite' => false]);
        $lists = $this->catalogue();
        self::assertTrue($lists['Vesper']['main']);
        self::assertFalse($lists['Advent']['favourite']);
        $this->post(route('lists.mark', ['list' => $vesper]), ['main' => false]);
        self::assertFalse($this->catalogue()['Vesper']['main']);
        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page->where('favourites', [['id' => $vesper, 'name' => 'Vesper']]));
        $this->post(route('lists.mark', ['list' => $vesper]), ['favourite' => 'perhaps'])->assertSessionHasErrors('favourite');

        // An archived favourite leaves the navigation until it is restored.
        $this->post(route('lists.state', ['list' => $vesper]), ['archived' => true]);
        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page->where('favourites', []));
    }

    #[Requirement('FR-LST-031')]
    #[Requirement('FR-LST-035')]
    #[Requirement('FR-LST-040')]
    public function test_lists_are_archived_hidden_duplicated_and_deleted_by_who_may(): void
    {
        $id = $this->saved('Advent');
        $builtIn = $this->catalogue()['Current events']['id'];
        self::assertIsInt($builtIn);

        $this->from(route('lists.show', ['list' => $id]))->post(route('lists.state', ['list' => $id]), ['archived' => true])
            ->assertRedirect(route('lists.show', ['list' => $id]))->assertInertiaFlashMissing('toast');
        self::assertTrue($this->catalogue()['Advent']['archived']);
        $this->post(route('lists.state', ['list' => $id]), ['archived' => false]);
        self::assertFalse($this->catalogue()['Advent']['archived']);

        // A built-in list is fixed: no editor, no archive, no delete; only an administrator hides it.
        $this->unavailable(route('lists.edit', ['list' => $builtIn]));
        $this->post(route('lists.state', ['list' => $builtIn]), ['archived' => true])->assertInertiaFlash('toast.message', __('lists.problem.built_in'));
        $this->post(route('lists.state', ['list' => $builtIn]), ['hidden' => true])->assertInertiaFlash('toast.message', __('lists.problem.not_allowed'));
        $this->delete(route('lists.destroy', ['list' => $builtIn]))->assertRedirect(route('lists.index'))->assertInertiaFlash('toast.message', __('lists.problem.built_in'));
        $this->actingAs($this->ada);
        $this->post(route('lists.state', ['list' => $builtIn]), ['hidden' => true])->assertSessionHasNoErrors();
        self::assertTrue($this->catalogue()['Current events']['hidden']);
        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page->where('administers', true));
        $this->get(route('lists.show', ['list' => $builtIn]))->assertInertia(fn (Assert $page) => $page->where('administers', true)->where('list.hidden', true)->where('list.builtIn', true)->where('list.name', 'Current events'));
        $this->actingAs($this->ben);
        self::assertArrayNotHasKey('Current events', $this->catalogue());
        $this->unavailable(route('lists.show', ['list' => $builtIn]));

        // A copy is private, belongs to who made it, and opens in the editor under a free name.
        $everything = $this->catalogue()['Everything current']['id'];
        $response = $this->post(route('lists.duplicate', ['list' => $everything]))->assertInertiaFlash('toast.message', __('lists.duplicated'));
        $copy = (int) basename(dirname((string) $response->headers->get('Location')));
        $response->assertRedirect(route('lists.edit', ['list' => $copy]));
        $this->get(route('lists.edit', ['list' => $copy]))->assertInertia(fn (Assert $page) => $page
            ->where('list.name', 'Everything current (copy)')
            ->where('list.visibility', 'private')
            ->where('list.owner', $this->id($this->ben))
            ->where('visibilities', ['all_users', 'private']));
        $this->post(route('lists.duplicate', ['list' => $everything]));
        self::assertArrayHasKey('Everything current (copy) 2', $this->catalogue());

        $this->delete(route('lists.destroy', ['list' => $copy]))->assertRedirect(route('lists.index'))->assertInertiaFlash('toast.message', __('lists.deleted'));
        self::assertArrayNotHasKey('Everything current (copy)', $this->catalogue());
        // Somebody else's list stays.
        $this->delete(route('lists.destroy', ['list' => $id]))->assertInertiaFlash('toast.message', __('lists.problem.not_allowed'));
        self::assertArrayHasKey('Advent', $this->catalogue());
    }

    #[Requirement('FR-LST-034')]
    public function test_an_action_on_several_lists_reports_each_list_it_skipped(): void
    {
        $advent = $this->saved('Advent');
        $vesper = $this->saved('Vesper');
        $builtIn = $this->catalogue()['My bookings']['id'];

        $this->post(route('lists.bulk'), ['action' => 'favourite', 'lists' => [$advent, $vesper, $builtIn]])
            ->assertRedirect(route('lists.index'))
            ->assertInertiaFlash('toast.type', 'success')
            ->assertInertiaFlash('toast.message', trans_choice('lists.bulk.favourite', 3, ['count' => 3]));
        self::assertTrue($this->catalogue()['My bookings']['favourite']);
        $this->post(route('lists.bulk'), ['action' => 'unfavourite', 'lists' => [$builtIn]])
            ->assertInertiaFlash('toast.message', trans_choice('lists.bulk.unfavourite', 1, ['count' => 1]));
        self::assertFalse($this->catalogue()['My bookings']['favourite']);

        $this->post(route('lists.bulk'), ['action' => 'delete', 'lists' => [$advent, $builtIn, 999_999]])
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', trans_choice('lists.bulk.delete', 1, ['count' => 1]).' '.__('lists.bulk.skipped', [
                'lists' => 'My bookings ('.__('lists.skipped.built_in').'), #999999 ('.__('lists.skipped.not_available').')',
            ]));
        $lists = $this->catalogue();
        self::assertArrayNotHasKey('Advent', $lists);
        self::assertArrayHasKey('Vesper', $lists);
        self::assertArrayHasKey('My bookings', $lists);

        $this->post(route('lists.bulk'), ['action' => 'rename', 'lists' => [$vesper]])->assertSessionHasErrors('action');
        $this->post(route('lists.bulk'), ['action' => 'delete', 'lists' => []])->assertSessionHasErrors('lists');
    }
}
