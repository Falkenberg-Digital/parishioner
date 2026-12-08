<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Lists;

use App\Adapters\Http\Lists\ListsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Contracts\PrintChannelColumns;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** A saved list filed under a print channel: its section in the catalogue and the channel's columns (FR-PUB-054, ADR-0098 item 7). */
#[CoversClass(ListsController::class)]
final class ListPrintChannelsTest extends TestCase
{
    use TenantDatabases;

    private const array ADVENT = ['a' => 'title', 'o' => 'contains', 'l' => 'and', 'v' => ['Advent'], 'r' => null];

    private Account $anna;

    private int $bulletin;

    private int $letter;

    protected function setUp(): void
    {
        parent::setUp();
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->anna = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($this->anna->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $catalogs = $this->app->make(BookingCatalogs::class);
        $bulletin = $catalogs->addEntry(CatalogKind::PrintChannel, 'Pfarreiblatt');
        $letter = $catalogs->addEntry(CatalogKind::PrintChannel, 'Wochenbrief');
        self::assertIsInt($bulletin);
        self::assertIsInt($letter);
        [$this->bulletin, $this->letter] = [$bulletin, $letter];
        $this->actingAs($this->anna);
        $organizer = $this->app->make(People::class)->register('Otto', 'Muster', null);
        $this->post(route('bookings.store'), ['kind' => 'event', 'organizer' => $organizer, 'status' => 'planned', 'parishes' => [$parish], 'title' => 'Adventskonzert', 'start' => '2027-12-19T17:00', 'end' => '2027-12-19T19:00'])->assertSessionHasNoErrors();
    }

    /** @param  array<string, mixed>  $more */
    private function saved(string $name, array $more = []): int
    {
        $response = $this->post(route('lists.store'), ['name' => $name, 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT], 'columns' => [['a' => 'start'], ['a' => 'title']], ...$more])->assertSessionHasNoErrors();

        return (int) basename((string) $response->headers->get('Location'));
    }

    /** @return list<string> the attributes of the columns the list shows */
    private function columns(int $list): array
    {
        $columns = [];
        $this->get(route('lists.show', $list))->assertOk()->assertInertia(function (Assert $page) use (&$columns): void {
            $columns = array_column($page->toArray()['props']['result']['columns'], 'attribute');
        });

        return $columns;
    }

    #[Requirement('FR-PUB-054')]
    public function test_a_list_is_filed_under_a_channel_and_shows_in_its_section_of_the_catalogue(): void
    {
        $this->get(route('lists.create'))->assertInertia(fn (Assert $page) => $page
            ->where('list.print_channel', null)
            ->where('printChannels', [['id' => $this->bulletin, 'name' => 'Pfarreiblatt'], ['id' => $this->letter, 'name' => 'Wochenbrief']]));
        $filed = $this->saved('Advent im Pfarreiblatt', ['print_channel' => $this->bulletin]);
        $this->saved('Advent');

        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page
            ->has('channels', 1)
            ->where('channels.0.id', $this->bulletin)
            ->where('channels.0.name', 'Pfarreiblatt')
            ->has('channels.0.lists', 1)
            ->where('channels.0.lists.0.id', $filed));
        $this->get(route('lists.show', $filed))->assertInertia(fn (Assert $page) => $page->where('list.printChannel', 'Pfarreiblatt'));
        $this->get(route('lists.edit', $filed))->assertInertia(fn (Assert $page) => $page->where('list.print_channel', $this->bulletin));

        // A deactivated channel keeps its lists, takes no new one and has no section of its own.
        self::assertNull($this->app->make(BookingCatalogs::class)->setActive(CatalogKind::PrintChannel, $this->bulletin, false));
        $this->get(route('lists.index'))->assertInertia(fn (Assert $page) => $page->where('channels', []));
        $this->get(route('lists.edit', $filed))->assertInertia(fn (Assert $page) => $page->has('printChannels', 2));
        $this->get(route('lists.create'))->assertInertia(fn (Assert $page) => $page->has('printChannels', 1));
        $this->post(route('lists.store'), ['name' => 'Neu', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [], 'print_channel' => $this->bulletin])
            ->assertSessionHasErrors(['print_channel' => __('lists.problem.unknown_print_channel')]);
        $this->post(route('lists.store'), ['name' => 'Neu', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [], 'print_channel' => 9999])
            ->assertSessionHasErrors(['print_channel' => __('lists.problem.unknown_print_channel')]);
        $this->put(route('lists.update', $filed), ['name' => 'Advent im Pfarreiblatt', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT], 'print_channel' => $this->bulletin])->assertSessionHasNoErrors();
        $this->put(route('lists.update', $filed), ['name' => 'Advent im Pfarreiblatt', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT], 'print_channel' => ''])->assertSessionHasNoErrors();
        $this->get(route('lists.edit', $filed))->assertInertia(fn (Assert $page) => $page->where('list.print_channel', null));
    }

    #[Requirement('FR-PUB-053')]
    #[Requirement('FR-PUB-054')]
    public function test_a_filed_list_shows_the_columns_of_its_channel_unless_its_reader_chose_their_own(): void
    {
        $filed = $this->saved('Advent im Pfarreiblatt', ['print_channel' => $this->bulletin]);
        self::assertSame(['start', 'title'], $this->columns($filed), 'A channel without columns of its own shows the list\'s.');

        self::assertTrue($this->app->make(PrintChannelColumns::class)->set($this->bulletin, ['title', 'rooms']));
        self::assertSame(['title', 'rooms'], $this->columns($filed));

        $this->put(route('lists.columns', $filed), ['columns' => ['start']])->assertSessionHasNoErrors();
        self::assertSame(['start'], $this->columns($filed));
        $this->put(route('lists.columns', $filed), ['columns' => null])->assertSessionHasNoErrors();
        self::assertSame(['title', 'rooms'], $this->columns($filed));

        // Taken out of the channel, the list shows its own columns again.
        $this->put(route('lists.update', $filed), ['name' => 'Advent im Pfarreiblatt', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [self::ADVENT], 'columns' => [['a' => 'start'], ['a' => 'title']]])->assertSessionHasNoErrors();
        self::assertSame(['start', 'title'], $this->columns($filed));
    }
}
