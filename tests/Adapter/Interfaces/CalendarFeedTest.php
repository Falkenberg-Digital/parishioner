<?php

declare(strict_types=1);

namespace Tests\Adapter\Interfaces;

use App\Adapters\Http\Lists\ListFeedsController;
use App\Adapters\Interfaces\CalendarFeed\CalendarFeedController;
use App\Adapters\Interfaces\CalendarFeed\FeedCalendar;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Lists\Application\FeedKeeping;
use App\Modules\Lists\Contracts\BuiltInList;
use App\Modules\Lists\Contracts\ListReader;
use App\Modules\Lists\Contracts\SavedList;
use App\Modules\Lists\Contracts\SavedLists;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingAssignment;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\BuildingDetails;
use App\Modules\Scheduling\Contracts\CatalogEntry;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\ResourceCatalog;
use App\Modules\Scheduling\Contracts\RoomDetails;
use App\Platform\Export\FeedCache;
use App\Platform\Export\FeedSettings;
use App\Platform\Export\ICalendar;
use App\Platform\Http\FeedOutput;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Calendar feeds (ADR-0102). It is 1 March 2027, 09:00 in Zurich. Ada administers and organizes the
 * concert, which Max reads at; the rehearsal is Ben's and not published; the vigil crosses the night
 * the clocks go forward; the cancelled one and the one from December stay out where they must.
 */
#[CoversClass(CalendarFeedController::class)]
#[CoversClass(FeedCalendar::class)]
#[CoversClass(ListFeedsController::class)]
#[CoversClass(FeedKeeping::class)]
#[CoversClass(FeedOutput::class)]
#[CoversClass(FeedCache::class)]
#[CoversClass(FeedSettings::class)]
#[CoversClass(ICalendar::class)]
final class CalendarFeedTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private Account $ada;

    private Account $ben;

    private int $list;

    private int $concert;

    protected function setUp(): void
    {
        parent::setUp();
        // As in production: computed feeds and the budgets outlive a request.
        config(['cache.default' => 'database']);
        $this->clock = new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $max = $this->app->make(People::class)->register('Max', 'Meier', 'max@example.ch');
        $this->ada = AccountFactory::new()->withTwoFactor()->create();
        $this->ben = AccountFactory::new()->withTwoFactor()->create();
        $permissions = $this->app->make(Permissions::class);
        $permissions->replace($this->ada->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::AdministerTenant)]);
        $permissions->replace($this->ben->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditOwnBookings)]);
        $catalog = $this->app->make(ResourceCatalog::class);
        $building = $catalog->addBuilding(new BuildingDetails($parish, 'Pfarreizentrum', 'Kirchplatz 1'));
        $group = $catalog->addGroup('Zentrum');
        self::assertIsInt($building);
        self::assertIsInt($group);
        $saal = $catalog->addRoom(new RoomDetails($building, $group, 'STM-SAAL', 'Saal'));
        $kirche = $catalog->addRoom(new RoomDetails($building, $group, 'STM-KIR', 'Kirche'));
        $catalogs = $this->app->make(BookingCatalogs::class);
        $area = $catalogs->addArea('Pfarrei', AreaLayer::Website, null);
        $reader = array_values(array_filter($catalogs->entries(CatalogKind::Role), static fn (CatalogEntry $entry): bool => $entry->key === 'reader'))[0]->id;
        self::assertIsInt($area);

        $event = ['kind' => BookingKind::Event, 'status' => EventStatus::Confirmed, 'organizer' => $this->ada->person_id, 'parishes' => [$parish], 'internalRemarks' => 'Schlüssel beim Sakristan', 'description' => 'Alle sind willkommen.'];
        $this->concert = $this->booking($this->ada, [...$event, 'title' => 'Konzert', 'start' => '2027-03-20 19:00', 'end' => '2027-03-20 21:00', 'rooms' => [$kirche], 'organizer' => $this->ada->person_id, 'contributors' => [$max], 'roles' => [new BookingAssignment($reader, $max)], 'publishWebsite' => true, 'publicationAreas' => [$area]]);
        $this->booking($this->ben, [...$event, 'title' => 'Probe', 'start' => '2027-03-10 18:00', 'end' => '2027-03-10 20:00', 'rooms' => [$saal], 'organizer' => $this->ben->person_id]);
        $this->booking($this->ada, [...$event, 'title' => 'Osternacht', 'start' => '2027-03-27 21:00', 'end' => '2027-03-28 05:00', 'rooms' => [$kirche]]);
        $this->booking($this->ada, [...$event, 'title' => 'Abgesagt', 'status' => EventStatus::Cancelled, 'start' => '2027-03-05 10:00', 'end' => '2027-03-05 11:00', 'publishWebsite' => true, 'publicationAreas' => [$area]]);
        $this->booking($this->ada, [...$event, 'title' => 'Advent', 'start' => '2026-12-01 10:00', 'end' => '2026-12-01 11:00']);

        $this->actingAs($this->ada);
        $saved = $this->post(route('lists.store'), ['name' => 'Anlässe', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => []])->assertSessionHasNoErrors();
        $this->list = (int) basename((string) $saved->headers->get('Location'));
    }

    /** @param array<string, mixed> $values */
    private function booking(Account $account, array $values): int
    {
        $id = $this->app->make(Bookings::class)->create(new BookingDraft(...$values), $account->id);
        self::assertIsInt($id);
        $this->app->make(Drain::class)->run();

        return $id;
    }

    /** Subscribes the signed-in account to a list in a format and returns the feed's path. */
    private function subscribe(string $format, ?int $list = null): string
    {
        $url = '';
        $this->post(route('lists.feeds.store', ['list' => $list ?? $this->list]), ['format' => $format])->assertOk()
            ->assertInertia(function (Assert $page) use (&$url): void {
                $page->component('lists/Feeds');
                $url = $page->toArray()['props']['issued']['url'] ?? '';
            });
        self::assertIsString($url);
        self::assertMatchesRegularExpression('#/feeds/pt_[A-Za-z0-9_-]{43}\.ics$#', $url);

        return (string) parse_url($url, PHP_URL_PATH);
    }

    private function calendar(string $path): string
    {
        $response = $this->get($path)->assertOk();
        self::assertSame(ICalendar::MEDIA_TYPE, $response->headers->get('Content-Type'));

        return (string) $response->getContent();
    }

    /** @return list<string> the unfolded content lines of the first event whose summary is given */
    private static function event(string $calendar, string $summary): array
    {
        $lines = explode("\r\n", str_replace("\r\n ", '', $calendar));
        $events = [];
        $current = null;
        foreach ($lines as $line) {
            if ($line === 'BEGIN:VEVENT') {
                $current = [];
            } elseif ($line === 'END:VEVENT' && $current !== null) {
                $events[] = $current;
                $current = null;
            } elseif ($current !== null) {
                $current[] = $line;
            }
        }
        foreach ($events as $event) {
            if (in_array('SUMMARY:'.$summary, $event, true)) {
                return $event;
            }
        }
        self::fail("No event {$summary}.");
    }

    #[Requirement('FR-LST-037')]
    #[Requirement('INT-CAL-002')]
    #[Requirement('INT-CAL-004')]
    #[Requirement('INT-CAL-016')]
    #[Requirement('INT-CAL-017')]
    #[Requirement('INT-CAL-021')]
    #[Requirement('INT-CAL-015')]
    public function test_the_standard_feed_holds_the_list_in_the_tenant_time_zone_without_internal_fields(): void
    {
        $path = $this->subscribe('ical_standard');
        auth()->logout();

        $calendar = $this->calendar($path);
        self::assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $calendar);
        self::assertStringEndsWith("END:VCALENDAR\r\n", $calendar);
        self::assertStringContainsString("X-WR-TIMEZONE:Europe/Zurich\r\n", $calendar);
        self::assertStringContainsString("BEGIN:VTIMEZONE\r\nTZID:Europe/Zurich\r\n", $calendar);
        self::assertStringContainsString("BEGIN:DAYLIGHT\r\nDTSTART:20270328T020000\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0200\r\n", $calendar);
        $concert = self::event($calendar, 'Konzert');
        self::assertContains("UID:booking-{$this->concert}@".parse_url(url('/'), PHP_URL_HOST), $concert);
        self::assertContains('DTSTART;TZID=Europe/Zurich:20270320T190000', $concert);
        self::assertContains('DTEND;TZID=Europe/Zurich:20270320T210000', $concert);
        self::assertContains('LOCATION:Kirche (Pfarreizentrum)', $concert);
        self::assertContains('DESCRIPTION:Alle sind willkommen.', $concert);
        self::assertContains('SEQUENCE:0', $concert);
        // The night the clocks go forward: 21:00 CET to 05:00 CEST, without ambiguity.
        $vigil = self::event($calendar, 'Osternacht');
        self::assertContains('DTSTART;TZID=Europe/Zurich:20270327T210000', $vigil);
        self::assertContains('DTEND;TZID=Europe/Zurich:20270328T050000', $vigil);
        self::assertContains('STATUS:CANCELLED', self::event($calendar, 'Abgesagt'));
        self::assertStringNotContainsString('Advent', $calendar, 'More than a month ago.');
        foreach (['Schlüssel', 'Max'] as $hidden) {
            self::assertStringNotContainsString($hidden, $calendar);
        }
        // The token works in the feed address only, and only for reading.
        $this->get('/dashboard', ['Authorization' => 'Bearer '.basename($path, '.ics')])->assertRedirect();
        $this->post($path)->assertStatus(405);
    }

    #[Requirement('INT-CAL-005')]
    #[Requirement('FR-USR-021')]
    public function test_the_internal_feed_names_the_people_and_duties(): void
    {
        $calendar = $this->calendar($this->subscribe('ical_internal'));

        $description = implode("\n", array_filter(self::event($calendar, 'Konzert'), static fn (string $line): bool => str_starts_with($line, 'DESCRIPTION:')));
        self::assertStringContainsString('Alle sind willkommen.', $description);
        $text = str_replace('\\n', "\n", $description);
        self::assertStringContainsString(ICalendar::text(__('feeds.internal.contributors', ['names' => 'Max Meier'])), $text);
        self::assertStringContainsString(ICalendar::text(__('catalogs.default.role.reader').': Max Meier'), $text);
        self::assertStringNotContainsString('Schlüssel', $calendar);
    }

    #[Requirement('INT-CAL-006')]
    #[Requirement('INT-CAL-022')]
    #[Requirement('FR-USR-022')]
    #[Requirement('INT-CAL-024')]
    public function test_the_short_public_feed_holds_the_published_bookings_with_title_time_and_place(): void
    {
        $calendar = $this->calendar($this->subscribe('ical_public_short'));

        $concert = self::event($calendar, 'Konzert');
        self::assertContains('LOCATION:Kirche (Pfarreizentrum)', $concert);
        self::assertEmpty(array_filter($concert, static fn (string $line): bool => str_starts_with($line, 'DESCRIPTION')));
        foreach (['Probe', 'Abgesagt', 'Osternacht', 'Max', 'Schlüssel', 'willkommen'] as $withheld) {
            self::assertStringNotContainsString($withheld, $calendar);
        }
    }

    #[Requirement('INT-CAL-008')]
    #[Requirement('INT-CAL-009')]
    #[Requirement('FR-USR-020')]
    public function test_the_occupancy_plans_show_occupied_time_and_rooms_only(): void
    {
        $plan = $this->calendar($this->subscribe('occupancy_plan'));
        foreach (['Konzert', 'Probe', 'Osternacht', 'Abgesagt', 'willkommen', 'Max'] as $withheld) {
            self::assertStringNotContainsString($withheld, $plan);
        }
        self::assertSame(3, substr_count($plan, 'SUMMARY:'.__('feeds.occupied')));
        self::assertStringContainsString('LOCATION:Saal (Pfarreizentrum)', $plan);

        $this->put(route('admin.settings.feeds'), ['interval' => 5, 'limit_token' => 60, 'limit_tenant' => 6000, 'start_event' => '07:00', 'end_event' => '23:00', 'start_rental' => '08:00', 'end_rental' => '22:00', 'start_blocked_period' => '00:00', 'end_blocked_period' => '23:59'])->assertSessionHasNoErrors();
        $days = $this->calendar($this->subscribe('occupancy_plan_default_time'));
        // The vigil touches two local days, each shown from 07:00 to 23:00.
        self::assertStringContainsString('DTSTART;TZID=Europe/Zurich:20270327T070000', $days);
        self::assertStringContainsString('DTSTART;TZID=Europe/Zurich:20270328T070000', $days);
        self::assertStringContainsString('DTEND;TZID=Europe/Zurich:20270328T230000', $days);
        self::assertStringNotContainsString('T210000', $days);
        self::assertSame(4, substr_count($days, 'BEGIN:VEVENT'));
    }

    #[Requirement('INT-CAL-007')]
    public function test_the_outlook_feed_follows_its_conventions_and_withholds_what_the_standard_one_does(): void
    {
        $calendar = $this->calendar($this->subscribe('ical_outlook_compatible'));

        self::assertStringContainsString("METHOD:PUBLISH\r\n", $calendar);
        self::assertStringContainsString("X-WR-CALNAME:Anlässe\r\n", $calendar);
        self::assertContains('X-MICROSOFT-CDO-BUSYSTATUS:BUSY', self::event($calendar, 'Konzert'));
        self::assertStringNotContainsString('Schlüssel', $calendar);
    }

    #[Requirement('INT-CAL-018')]
    #[Requirement('INT-CAL-019')]
    #[Requirement('INT-CAL-016')]
    public function test_a_feed_is_cached_for_its_interval_and_follows_changes_of_the_list_and_its_bookings(): void
    {
        $path = $this->subscribe('ical_standard');
        $first = $this->get($path)->assertOk()->assertHeader('Cache-Control', 'max-age=900, private');
        $tag = (string) $first->headers->get('ETag');
        $this->get($path, ['If-None-Match' => $tag])->assertStatus(304);

        // A change within the interval is not computed again; after it, the feed shows it with a new validator.
        $this->clock->advance(new DateInterval('PT5M'));
        $current = $this->app->make(Bookings::class)->find($this->concert);
        self::assertNotNull($current);
        self::assertNull($this->app->make(Bookings::class)->update($this->concert, new BookingDraft(BookingKind::Event, 'Frühlingskonzert', '2027-03-20 19:00', '2027-03-20 21:00', status: EventStatus::Confirmed, organizer: $current->organizer, parishes: $current->parishes, rooms: $current->rooms), $this->ada->id));
        self::assertStringContainsString('SUMMARY:Konzert', $this->calendar($path));
        $this->travel(16)->minutes();
        $changed = $this->get($path)->assertOk();
        self::assertNotSame($tag, $changed->headers->get('ETag'));
        $event = self::event((string) $changed->getContent(), 'Frühlingskonzert');
        self::assertContains('SEQUENCE:300', $event);

        // A changed list keeps its address; a deleted one gives an empty calendar once, then nothing.
        $this->put(route('lists.update', ['list' => $this->list]), ['name' => 'Konzerte', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => [['a' => 'title', 'o' => 'contains', 'v' => ['konzert']]]])->assertSessionHasNoErrors();
        $this->travel(16)->minutes();
        $this->assertStringNotContainsString('Probe', $this->calendar($path));
        $this->delete(route('lists.destroy', ['list' => $this->list]));
        $this->travel(16)->minutes();
        $empty = $this->calendar($path);
        self::assertStringNotContainsString('BEGIN:VEVENT', $empty);
        $this->travel(16)->minutes();
        $this->get($path)->assertNotFound();
    }

    #[Requirement('INT-CAL-012')]
    #[Requirement('INT-CAL-013')]
    #[Requirement('INT-CAL-025')]
    public function test_an_account_lists_and_ends_its_feeds_and_an_ended_feed_answers_nothing_at_once(): void
    {
        $standard = $this->subscribe('ical_standard');
        $plan = $this->subscribe('occupancy_plan');
        $this->calendar($standard);
        $this->calendar($standard);

        $feeds = [];
        $this->get(route('lists.feeds.index', ['list' => $this->list]))->assertOk()->assertInertia(function (Assert $page) use (&$feeds): void {
            $page->component('lists/Feeds')->has('feeds', 2)->where('issued', null);
            $feeds = $page->toArray()['props']['feeds'];
        });
        self::assertIsArray($feeds);
        self::assertSame(['occupancy_plan', 'ical_standard'], array_column($feeds, 'format'));
        self::assertSame([0, 2], array_column($feeds, 'uses'));
        $this->get(route('tokens.edit'))->assertInertia(fn (Assert $page) => $page->where('tokens.1.format', 'ical_standard')->where('tokens.1.uses', 2));

        $this->delete(route('lists.feeds.destroy', ['list' => $this->list, 'accessToken' => $feeds[1]['id']]))->assertRedirect(route('lists.feeds.index', ['list' => $this->list]));
        $this->get($standard)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $this->calendar($plan);
        // Another account cannot end it, and a feed token opens no other list.
        $this->actingAs($this->ben);
        $this->delete(route('lists.feeds.destroy', ['list' => $this->list, 'accessToken' => $feeds[0]['id']]));
        $this->calendar($plan);
    }

    #[Requirement('INT-CAL-011')]
    public function test_a_list_that_depends_on_the_reader_gives_each_account_its_own_feed(): void
    {
        $mine = array_values(array_filter($this->app->make(SavedLists::class)->visible(new ListReader($this->ada->id, $this->ada->person_id, true)), static fn (SavedList $list): bool => $list->builtIn === BuiltInList::MyBookings))[0]->id;
        $adas = $this->subscribe('ical_standard', $mine);
        $this->actingAs($this->ben);
        $bens = $this->subscribe('ical_standard', $mine);
        auth()->logout();

        self::assertStringContainsString('SUMMARY:Konzert', $this->calendar($adas));
        self::assertStringNotContainsString('Probe', $this->calendar($adas));
        self::assertStringContainsString('SUMMARY:Probe', $this->calendar($bens));
        self::assertStringNotContainsString('Konzert', $this->calendar($bens));

        // A deactivated account's feed stops at once.
        DB::table('accounts')->where('id', $this->ben->id)->update(['status' => AccountStatus::Deactivated->value]);
        $this->get($bens)->assertNotFound();
    }

    #[Requirement('INT-CAL-020')]
    #[Requirement('NFR-SEC-035')]
    public function test_a_feed_beyond_its_limit_is_refused_with_a_time_to_retry_and_keeps_working_afterwards(): void
    {
        $this->put(route('admin.settings.feeds'), ['interval' => 15, 'limit_token' => 2, 'limit_tenant' => 6000, 'start_event' => '08:00', 'end_event' => '22:00', 'start_rental' => '08:00', 'end_rental' => '22:00', 'start_blocked_period' => '08:00', 'end_blocked_period' => '22:00'])->assertSessionHasNoErrors();
        $path = $this->subscribe('ical_standard');
        $this->get($path)->assertOk();
        $this->get($path)->assertOk();

        $refused = $this->get($path)->assertStatus(429);
        self::assertGreaterThan(0, (int) $refused->headers->get('Retry-After'));
        $this->travel(61)->minutes();
        $this->get($path)->assertOk();
    }

    #[Requirement('INT-CAL-018')]
    #[Requirement('INT-CAL-020')]
    public function test_the_administrator_keeps_the_feed_settings_within_their_bounds(): void
    {
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('feeds.interval', 15)->where('feeds.tokenLimit', 60)->where('feeds.tenantLimit', 6000)->where('feeds.times.0', ['kind' => 'event', 'times' => ['08:00', '22:00']]));
        $valid = ['interval' => 30, 'limit_token' => 10, 'limit_tenant' => 100, 'start_event' => '06:00', 'end_event' => '21:00', 'start_rental' => '08:00', 'end_rental' => '22:00', 'start_blocked_period' => '08:00', 'end_blocked_period' => '22:00'];

        $this->put(route('admin.settings.feeds'), [...$valid, 'interval' => 4])->assertSessionHasErrors('interval');
        $this->put(route('admin.settings.feeds'), [...$valid, 'limit_token' => 0])->assertSessionHasErrors('limit_token');
        $this->put(route('admin.settings.feeds'), [...$valid, 'end_event' => '05:00'])->assertSessionHasErrors('times');
        $this->put(route('admin.settings.feeds'), $valid)->assertSessionHasNoErrors();
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('feeds.interval', 30)->where('feeds.tokenLimit', 10)->where('feeds.tenantLimit', 100)->where('feeds.times.0.times', ['06:00', '21:00']));

        $this->actingAs($this->ben);
        $this->put(route('admin.settings.feeds'), $valid)->assertForbidden();
    }
}
