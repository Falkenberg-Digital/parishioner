<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Home;

use App\Adapters\Http\Home\DashboardController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Lists\Contracts\BuiltInList;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDetails;
use App\Modules\Lists\Contracts\ListMarks;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\ListVisibility;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\Metrics\Application\Figures;
use App\Modules\Metrics\Contracts\BookingFigure;
use App\Modules\Metrics\Contracts\Dashboard;
use App\Modules\Metrics\Contracts\DashboardFigures;
use App\Modules\Metrics\Contracts\Trends;
use App\Modules\Metrics\Contracts\UpcomingFigure;
use App\Modules\Metrics\Infrastructure\MetricsServiceProvider;
use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceDraft;
use App\Modules\People\Contracts\AbsenceSetup;
use App\Modules\People\Contracts\Directory;
use App\Modules\People\Contracts\SetupKind;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The dashboard with the key figures of the moment (ADR-0108): what waits for the account, what
 * comes, what it saved, what is published and who is there. It is 10 December 2026 in the morning;
 * the tenant lives in Europe/Zurich.
 *
 * @phpstan-type Figure array{key: string, value: int, href: string, change: int|null}
 */
#[CoversClass(DashboardController::class)]
#[CoversClass(Figures::class)]
#[CoversClass(BookingFigure::class)]
#[CoversClass(UpcomingFigure::class)]
#[CoversClass(DashboardFigures::class)]
#[CoversClass(Trends::class)]
#[CoversClass(Dashboard::class)]
#[CoversClass(MetricsServiceProvider::class)]
final class DashboardTest extends TestCase
{
    use TenantDatabases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-10 09:00:00 UTC')));
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_an_account_without_permissions_sees_the_figures_it_may_know(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $person = PersonFactory::new()->create();
        $this->actingAs($account);

        $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));
        $figures = $this->figures();

        self::assertSame([
            'notices', 'today', 'next_7', 'next_30', 'own', 'lists', 'people',
        ], array_column($figures, 'key'));
        // Without the permission to decide, no figure of approvals; without a staff group, none of absences.
        self::assertNull($this->figure($figures, 'approvals'));
        self::assertNull($this->figure($figures, 'absent'));
        // The group of the publishing is left out for an account that may not manage the news.
        self::assertNull($this->figure($figures, 'posts_visible'));
        self::assertNull($this->figure($figures, 'posts_drafts'));
        // A figure of zero stays.
        self::assertSame(0, $this->figure($figures, 'notices')['value']);
        self::assertSame(0, $this->figure($figures, 'today')['value']);
        self::assertSame(0, $this->figure($figures, 'next_7')['value']);
        self::assertSame(0, $this->figure($figures, 'own')['value']);
        // The persons of the directory that are not archived: the account and one other.
        self::assertSame(2, $this->figure($figures, 'people')['value']);
        // The lists the system keeps are there.
        self::assertSame(5, $this->figure($figures, 'lists')['value']);

        // An unread notice of the account is counted.
        DB::table('change_notices')->insert([
            'account_id' => $account->id,
            'booking_id' => 1,
            'revision' => 1,
            'change' => 'changed',
            'changes' => json_encode(['title' => ['Titel', 'Neuer Titel']]),
            'changed_at' => '2026-12-10 09:00:00',
            'in_inbox' => true,
            'digest_state' => 'suppressed',
            'created_at' => '2026-12-10 09:00:00',
        ]);
        self::assertSame(1, $this->figure($this->figures(), 'notices')['value']);

        // An archived person is not counted.
        $this->app->make(Directory::class)->setArchived($person->id, true, $account->id);
        self::assertSame(1, $this->figure($this->figures(), 'people')['value']);
    }

    public function test_the_figures_of_the_bookings_count_what_comes_and_lead_to_it(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->booking(['title' => 'Gestern', 'starts_at' => '2026-12-09 08:00:00', 'ends_at' => '2026-12-09 10:00:00']);
        $this->booking(['title' => 'Heute', 'starts_at' => '2026-12-10 08:00:00', 'ends_at' => '2026-12-10 10:00:00', 'organizer_person_id' => $account->person_id]);
        $this->booking(['title' => 'In drei Tagen', 'starts_at' => '2026-12-13 08:00:00', 'ends_at' => '2026-12-13 10:00:00']);
        $this->booking(['title' => 'In zwanzig Tagen', 'starts_at' => '2026-12-30 08:00:00', 'ends_at' => '2026-12-30 10:00:00']);
        $this->booking(['title' => 'In vierzig Tagen', 'starts_at' => '2027-01-19 08:00:00', 'ends_at' => '2027-01-19 10:00:00']);
        $this->booking(['title' => 'Abgesagt', 'starts_at' => '2026-12-12 08:00:00', 'ends_at' => '2026-12-12 10:00:00', 'status' => 'cancelled']);
        $this->booking(['title' => 'Geplant', 'starts_at' => '2026-12-14 08:00:00', 'ends_at' => '2026-12-14 10:00:00', 'status' => 'planned']);
        $this->booking(['kind' => 'rental', 'status' => null, 'title' => 'Vermietung', 'starts_at' => '2026-12-15 08:00:00', 'ends_at' => '2026-12-15 10:00:00']);
        $this->booking(['kind' => 'blocked_period', 'status' => null, 'title' => 'Sperrzeit', 'starts_at' => '2026-12-16 08:00:00', 'ends_at' => '2026-12-16 10:00:00']);
        $this->actingAs($account);

        $figures = $this->figures();

        self::assertSame(1, $this->figure($figures, 'today')['value']);
        // The cancelled event does not come; the rental and the blocked period have no status and come all the same.
        self::assertSame(5, $this->figure($figures, 'next_7')['value']);
        self::assertSame(6, $this->figure($figures, 'next_30')['value']);
        // The change against the days of the same length before them.
        self::assertSame(4, $this->figure($figures, 'next_7')['change']);
        self::assertSame(5, $this->figure($figures, 'next_30')['change']);
        // The other figures have no change.
        self::assertNull($this->figure($figures, 'today')['change']);
        // The event of today is the only one the account is involved in.
        self::assertSame(1, $this->figure($figures, 'own')['value']);

        // Every figure of bookings leads to the bookings behind it.
        foreach (['today', 'next_7', 'next_30'] as $key) {
            $figure = $this->figure($figures, $key);
            self::assertNotNull($figure);
            self::assertSame($figure['value'], $this->total($figure['href']));
        }
    }

    public function test_the_trends_show_the_weeks_around_today_and_the_days_of_the_week(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->booking(['title' => 'Heute', 'starts_at' => '2026-12-10 08:00:00', 'ends_at' => '2026-12-10 10:00:00']);
        // A Wednesday of the weeks before the current one.
        $this->booking(['title' => 'Vergangene Woche', 'starts_at' => '2026-11-25 08:00:00', 'ends_at' => '2026-11-25 10:00:00']);
        $this->actingAs($account);

        $trends = $this->trends();

        // Twelve weeks before the current one, it, and twelve after it.
        self::assertCount(25, $trends['weeks']);
        self::assertSame('2026-09-14', $trends['weeks'][0]['first']);
        self::assertSame('2026-12-07', $trends['weeks'][12]['first']);
        self::assertSame('2027-03-01', $trends['weeks'][24]['first']);
        self::assertSame(1, $trends['weeks'][12]['events']);
        self::assertSame(0, $trends['weeks'][12]['rentals']);
        self::assertSame(0, $trends['weeks'][12]['blocked_periods']);
        // The days of the week in the order of the tenant, which starts its week on Monday.
        self::assertSame([1, 2, 3, 4, 5, 6, 7], array_column($trends['weekdays'], 'day'));
        self::assertSame([1 => 0, 2 => 0, 3 => 1, 4 => 0, 5 => 0, 6 => 0, 7 => 0], array_column($trends['weekdays'], 'bookings', 'day'));
        // No room was booked.
        self::assertSame([], $trends['rooms']);
    }

    public function test_an_account_that_may_manage_the_news_sees_the_figures_of_the_posts(): void
    {
        $editor = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($editor->id, [new Grant(Permission::ManageNews)]);
        $area = $this->app->make(BookingCatalogs::class)->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->actingAs($editor);
        $this->post(route('posts.store'), $this->form($area, 'Pfarreigest'))->assertSessionHasNoErrors();
        $this->post(route('posts.store'), $this->form($area, 'Entwurf'))->assertSessionHasNoErrors();
        $posts = $this->app->make(NewsPosts::class)->all();
        $published = null;
        foreach ($posts as $post) {
            if ($post->title === 'Pfarreigest') {
                $published = $post->id;
            }
        }
        self::assertIsInt($published);
        $this->put(route('posts.status', $published), ['status' => 'finished'])->assertSessionHasNoErrors();

        $figures = $this->figures();

        self::assertSame(1, $this->figure($figures, 'posts_visible')['value']);
        self::assertSame(1, $this->figure($figures, 'posts_drafts')['value']);
        self::assertSame(route('posts.index', ['view' => 'published'], absolute: false), $this->figure($figures, 'posts_visible')['href']);
        self::assertSame(route('posts.index', ['view' => 'drafts'], absolute: false), $this->figure($figures, 'posts_drafts')['href']);
        // An account that may not manage the news sees no figure of posts.
        self::assertNull($this->figure($figures, 'approvals'));
    }

    public function test_an_account_that_may_approve_sees_the_bookings_that_wait_for_it(): void
    {
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal', 0, 0, null, true));
        self::assertIsInt($saal);
        $editor = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($editor->id, [new Grant(Permission::CreateBookings)]);
        $booking = $this->app->make(Bookings::class)->create(new BookingDraft(
            kind: BookingKind::Event,
            title: 'Adventskonzert',
            start: '2026-12-20 17:00',
            end: '2026-12-20 19:00',
            status: EventStatus::Confirmed,
            organizer: $editor->person_id,
            parishes: [$parish],
            rooms: [$saal],
        ), $editor->id);
        self::assertIsInt($booking);
        $approver = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($approver->id, [new Grant(Permission::ApproveRooms, [$parish])]);

        $this->actingAs($approver);
        $figures = $this->figures();

        self::assertSame(1, $this->figure($figures, 'approvals')['value']);
        self::assertSame(route('approvals.index', absolute: false), $this->figure($figures, 'approvals')['href']);
        // An account that may not manage the news sees no figure of posts.
        self::assertNull($this->figure($figures, 'posts_visible'));
    }

    public function test_the_figures_of_the_absences_count_every_person_once(): void
    {
        $keeper = AccountFactory::new()->withTwoFactor()->create();
        $anna = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster'])->id;
        $setup = $this->app->make(AbsenceSetup::class);
        $groups = $setup->entries(SetupKind::StaffGroup);
        $types = $setup->entries(SetupKind::AbsenceType);
        $setup->setMembers($groups[0]->id, [$anna], $keeper->id);
        $setup->setKeepers($groups[0]->id, [$keeper->id], $keeper->id);
        $book = $this->app->make(AbsenceBook::class);
        $book->record(new AbsenceDraft($anna, $groups[0]->id, $types[0]->id, [['2026-12-10', '2026-12-10']]), $keeper->id);
        $book->record(new AbsenceDraft($anna, $groups[0]->id, $types[1]->id, [['2026-12-10', '2026-12-11']]), $keeper->id);

        $this->actingAs($keeper);
        $figures = $this->figures();

        self::assertSame(1, $this->figure($figures, 'absent')['value']);
        self::assertSame(route('absences.index', absolute: false), $this->figure($figures, 'absent')['href']);

        // An account that keeps no staff group sees no figure of absences.
        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());
        self::assertNull($this->figure($this->figures(), 'absent'));
    }

    public function test_the_figures_of_the_lists_count_what_the_account_may_see(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $other = AccountFactory::new()->withTwoFactor()->create();
        $reader = new ListReader($account->id, $account->person_id, false);
        $lists = $this->app->make(SavedLists::class);
        $mine = $lists->add($reader, new ListDetails('Meine Liste', null, null, ListVisibility::AllUsers, new ListDefinition([BookingKind::Event])));
        self::assertIsInt($mine);
        $private = $lists->add($reader, new ListDetails('Meine private Liste', null, null, ListVisibility::Private, new ListDefinition([BookingKind::Event])));
        self::assertIsInt($private);
        $archived = $lists->add($reader, new ListDetails('Archivierte Liste', null, null, ListVisibility::AllUsers, new ListDefinition([BookingKind::Event])));
        self::assertIsInt($archived);
        $lists->setArchived($reader, $archived, true);
        // The list of another account stays private and is not counted.
        $stranger = $lists->add(new ListReader($other->id, $other->person_id, false), new ListDetails('Fremde Liste', null, null, ListVisibility::Private, new ListDefinition([BookingKind::Event])));
        self::assertIsInt($stranger);
        // A favourite is a mark of the account, not a list of its own.
        $this->app->make(ListMarks::class)->setFavourite($reader, $mine, true);

        $this->actingAs($account);
        $figures = $this->figures();

        self::assertSame(7, $this->figure($figures, 'lists')['value']);
        self::assertSame(route('lists.index', absolute: false), $this->figure($figures, 'lists')['href']);
    }

    public function test_an_account_that_does_not_see_the_list_of_its_own_bookings_sees_no_figure_of_them(): void
    {
        $administrator = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($administrator->id, [new Grant(Permission::AdministerTenant)]);
        $reader = new ListReader($administrator->id, $administrator->person_id, true);
        $lists = $this->app->make(SavedLists::class);
        $own = null;
        foreach ($lists->visible($reader) as $list) {
            if ($list->builtIn === BuiltInList::MyBookings) {
                $own = $list;
            }
        }
        self::assertNotNull($own);
        self::assertNull($lists->setHidden($reader, $own->id, true));

        $this->actingAs(AccountFactory::new()->withTwoFactor()->create());
        $figures = $this->figures();

        self::assertNull($this->figure($figures, 'own'));
        self::assertSame(4, $this->figure($figures, 'lists')['value']);
    }

    /**
     * The figures of the dashboard as the page shows them.
     *
     * @return list<Figure>
     */
    private function figures(): array
    {
        $props = $this->props();
        self::assertArrayHasKey('figures', $props);

        /** @var list<Figure> $figures */
        $figures = $props['figures'];

        return $figures;
    }

    /**
     * The trends of the dashboard as the page shows them.
     *
     * @return array{weeks: list<array{first: string, events: int, rentals: int, blocked_periods: int, last_year: int|null}>, weekdays: list<array{day: int, bookings: int}>, rooms: list<array{name: string, this_month: int, last_month: int}>}
     */
    private function trends(): array
    {
        $props = $this->props();
        self::assertArrayHasKey('trends', $props);

        /** @var array{weeks: list<array{first: string, events: int, rentals: int, blocked_periods: int, last_year: int|null}>, weekdays: list<array{day: int, bookings: int}>, rooms: list<array{name: string, this_month: int, last_month: int}>} $trends */
        $trends = $props['trends'];

        return $trends;
    }

    /**
     * The props of the dashboard.
     *
     * @return array<string, mixed>
     */
    private function props(): array
    {
        $props = [];
        $this->get(route('dashboard'))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);

        return $props;
    }

    /**
     * The figure of a key, or null when the dashboard does not show it.
     *
     * @param  list<Figure>  $figures
     * @return ?Figure
     */
    private function figure(array $figures, string $key): ?array
    {
        foreach ($figures as $figure) {
            if ($figure['key'] === $key) {
                return $figure;
            }
        }

        return null;
    }

    /** The number of bookings the search behind a figure finds. */
    private function total(string $href): int
    {
        $props = [];
        $this->get($href)->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
            $props = $page->toArray()['props'];
        });
        self::assertIsArray($props);
        self::assertArrayHasKey('result', $props);
        self::assertIsArray($props['result']);

        return (int) $props['result']['total'];
    }

    /**
     * The form of a news post.
     *
     * @return array<string, mixed>
     */
    private function form(int $area, string $title): array
    {
        return ['title' => $title, 'lead' => 'Alle sind eingeladen.', 'author' => '', 'start_date' => '2026-12-01', 'start_time' => '', 'end_date' => '', 'end_time' => '', 'areas' => [$area]];
    }

    /**
     * A booking of the tenant.
     *
     * @param  array<string, mixed>  $values
     */
    private function booking(array $values): int
    {
        return (int) DB::table('bookings')->insertGetId($values + [
            'kind' => 'event',
            'status' => 'confirmed',
            'created_by' => 999,
            'created_at' => '2026-11-01 08:00:00',
            'last_changed_by' => 999,
            'last_changed_at' => '2026-11-01 08:00:00',
        ]);
    }
}
