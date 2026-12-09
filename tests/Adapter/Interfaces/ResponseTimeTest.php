<?php

declare(strict_types=1);

namespace Tests\Adapter\Interfaces;

use App\Adapters\Interfaces\CalendarFeed\CalendarFeedController;
use App\Adapters\Interfaces\PublicWeb\PublicWebController;
use App\Adapters\Interfaces\PublicWeb\PublishedFields;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Response time of public output and feeds over a year of published bookings (NFR-PERF-007, the
 * default assumption of OQ-146, ADR-0105 item 7): the 95th percentile within 1 second uncached and
 * within 200 ms for a conditional request answered from the validators. It runs on the CI machine,
 * not at reference scale, which stays a nightly concern (ADR-0087).
 */
#[CoversClass(PublicWebController::class)]
#[CoversClass(CalendarFeedController::class)]
final class ResponseTimeTest extends TestCase
{
    use TenantDatabases;

    private const int REQUESTS = 20;

    /** @param Closure(): TestResponse $request */
    private static function p95(Closure $request, bool $cached): float
    {
        $times = [];
        for ($i = 0; $i < self::REQUESTS; $i++) {
            if (! $cached) {
                // Nothing computed survives: no stored answer, no stored calendar, no spent budget.
                Cache::flush();
            }
            $start = hrtime(true);
            $request();
            $times[] = (hrtime(true) - $start) / 1e6;
        }
        sort($times);

        return $times[(int) ceil(0.95 * count($times)) - 1];
    }

    #[Requirement('NFR-PERF-007')]
    public function test_a_year_of_published_bookings_is_served_in_time_from_public_output_and_a_feed(): void
    {
        config(['cache.default' => 'database']);
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-01-01 08:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $eva = $this->app->make(People::class)->register('Eva', 'Muster', 'eva@example.ch');
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings)]);
        $area = $this->app->make(BookingCatalogs::class)->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($area);
        $bookings = $this->app->make(Bookings::class);
        $day = new DateTimeImmutable('2027-01-01');
        for ($i = 0; $i < 365; $i++) {
            $date = $day->modify("+{$i} days")->format('Y-m-d');
            $id = $bookings->create(new BookingDraft(kind: BookingKind::Event, title: 'Gottesdienst '.$i, start: $date.' 10:00', end: $date.' 11:00', description: 'Alle sind willkommen.', status: EventStatus::Confirmed, organizer: $eva, parishes: [$parish], publishWebsite: true, publicationAreas: [$area]), $account->id);
            self::assertIsInt($id);
        }
        $this->app->make(Drain::class)->run();

        $path = '/public/v1/areas/'.$this->app->make(PublicIdentifiers::class)->of(PublishedFields::AREA, $area).'/bookings';
        $first = $this->get($path)->assertOk();
        self::assertCount(365, (array) $first->json('data'));
        $tag = (string) $first->headers->get('ETag');

        $this->actingAs($account);
        $saved = $this->post(route('lists.store'), ['name' => 'Anlässe', 'visibility' => 'all_users', 'kinds' => ['event'], 'rows' => []])->assertSessionHasNoErrors();
        $url = '';
        $this->post(route('lists.feeds.store', ['list' => (int) basename((string) $saved->headers->get('Location'))]), ['format' => 'ical_standard'])->assertOk()
            ->assertInertia(function (Assert $page) use (&$url): void {
                $url = $page->toArray()['props']['issued']['url'] ?? '';
            });
        self::assertIsString($url);
        $feed = (string) parse_url($url, PHP_URL_PATH);
        auth()->logout();
        $calendar = $this->get($feed)->assertOk();
        self::assertSame(365, substr_count((string) $calendar->getContent(), 'BEGIN:VEVENT'));
        $feedTag = (string) $calendar->headers->get('ETag');

        $uncached = self::p95(fn (): TestResponse => $this->get($path)->assertOk(), false);
        $feedUncached = self::p95(fn (): TestResponse => $this->get($feed)->assertOk(), false);
        Cache::flush();
        $this->get($path)->assertOk();
        $this->get($feed)->assertOk();
        $cached = self::p95(fn (): TestResponse => $this->withHeaders(['If-None-Match' => $tag])->get($path)->assertStatus(304), true);
        $feedCached = self::p95(fn (): TestResponse => $this->withHeaders(['If-None-Match' => $feedTag])->get($feed)->assertStatus(304), true);

        self::assertLessThan(1000.0, $uncached, sprintf('public output, uncached: p95 %.0f ms', $uncached));
        self::assertLessThan(1000.0, $feedUncached, sprintf('feed, uncached: p95 %.0f ms', $feedUncached));
        self::assertLessThan(200.0, $cached, sprintf('public output, conditional: p95 %.0f ms', $cached));
        self::assertLessThan(200.0, $feedCached, sprintf('feed, conditional: p95 %.0f ms', $feedCached));
        fwrite(STDERR, sprintf("NFR-PERF-007 p95: output %.0f/%.0f ms, feed %.0f/%.0f ms\n", $uncached, $cached, $feedUncached, $feedCached));
    }
}
