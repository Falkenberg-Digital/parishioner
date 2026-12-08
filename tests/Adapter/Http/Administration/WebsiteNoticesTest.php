<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Administration;

use App\Adapters\Http\Administration\PublishingSettingsController;
use App\Adapters\Http\Administration\RegionalSettingsController;
use App\Adapters\Http\Administration\WebsiteStatus;
use App\Adapters\Http\Posts\PostsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Publication\NotifyWebsite;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Publication\SendWebsiteNotice;
use App\Platform\Publication\WebsiteDeliveries;
use App\Platform\Publication\WebsiteEndpoint;
use App\Platform\Publication\WebsiteNotices;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * Change notices to the tenant's website (FR-PUB-060, INT-WEB-002, INT-WEB-019, ADR-0100 item 12).
 * The website listens at https://www.pfarrei.ch/hook; the post "Pfarreifest" is in the area
 * "Pfarrei".
 */
#[CoversClass(PublishingSettingsController::class)]
#[CoversClass(RegionalSettingsController::class)]
#[CoversClass(WebsiteStatus::class)]
#[CoversClass(PostsController::class)]
#[CoversClass(WebsiteEndpoint::class)]
#[CoversClass(WebsiteNotices::class)]
#[CoversClass(WebsiteDeliveries::class)]
#[CoversClass(NotifyWebsite::class)]
#[CoversClass(SendWebsiteNotice::class)]
final class WebsiteNoticesTest extends TestCase
{
    use TenantDatabases;

    private const string HOOK = 'https://www.pfarrei.ch/hook';

    private NewsPosts $posts;

    private int $area;

    private int $parish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC')));
        // As in production: a failed attempt waits in the queue for its next turn.
        config(['queue.default' => 'database']);
        $this->posts = $this->app->make(NewsPosts::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $area = $this->app->make(BookingCatalogs::class)->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->area = $area;
    }

    /** @param list<Permission> $permissions */
    private function account(array $permissions): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, array_map(static fn (Permission $permission): Grant => new Grant($permission), $permissions));

        return $account;
    }

    /** Sets the address and makes a key as the administrator; returns the key shown once. */
    private function connect(): string
    {
        $this->actingAs($this->account([Permission::AdministerTenant]));
        $this->put(route('admin.settings.website'), ['address' => self::HOOK])->assertSessionHasNoErrors();
        $this->post(route('admin.settings.website-key'))->assertRedirect(route('admin.settings.edit'));
        $key = $this->app->make(WebsiteEndpoint::class)->key();
        self::assertIsString($key);

        return $key;
    }

    private function draft(string $title): int
    {
        $id = $this->posts->add(new PostDraft($title, 'Alle sind eingeladen.', null, new PostMoment('2027-02-01', null), null, areas: [$this->area]), $this->account([])->id);
        self::assertIsInt($id);

        return $id;
    }

    /** A booking's change notice is queued while the drain handles the booking's change, so it goes out with the next drain. */
    private function drain(): void
    {
        $this->app->make(Drain::class)->run();
        $this->app->make(Drain::class)->run();
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    public function test_an_administrator_names_the_address_and_gets_a_signing_key_once(): void
    {
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->put(route('admin.settings.website'), ['address' => self::HOOK])->assertForbidden();
        $this->post(route('admin.settings.website-key'))->assertForbidden();

        $admin = $this->account([Permission::AdministerTenant]);
        $this->actingAs($admin);
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('website', ['address' => null, 'hasKey' => false, 'records' => []]));
        foreach (['http://www.pfarrei.ch/hook', 'https://user:pw@www.pfarrei.ch/hook', 'www.pfarrei.ch', 'https://www.pfarrei.ch/#x'] as $refused) {
            $this->put(route('admin.settings.website'), ['address' => $refused])->assertSessionHasErrors(['address' => __('admin.website.address_not_https')]);
        }
        $this->put(route('admin.settings.website'), ['address' => str_repeat('a', WebsiteEndpoint::ADDRESS_LENGTH + 1)])->assertSessionHasErrors('address');
        $this->put(route('admin.settings.website'), ['address' => ' '.self::HOOK.' '])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));
        self::assertFalse($this->app->make(WebsiteEndpoint::class)->ready(), 'Without a key nothing goes out.');

        $response = $this->post(route('admin.settings.website-key'));
        $first = $this->app->make(WebsiteEndpoint::class)->key();
        self::assertIsString($first);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $response->assertInertiaFlash('websiteKey', $first);
        self::assertSame(0, DB::table('website_keys')->where('sealed', 'like', '%'.$first.'%')->count(), 'The key is stored encrypted.');
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('website.address', self::HOOK)->where('website.hasKey', true)->missing('flash.websiteKey'));
        $this->post(route('admin.settings.website-key'));
        self::assertNotSame($first, $this->app->make(WebsiteEndpoint::class)->key(), 'A new key replaces the old one.');
        self::assertSame(1, DB::table('website_keys')->count());
        $audit = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'website.key_created'), 1, 10)->records;
        self::assertCount(2, $audit);
        self::assertStringNotContainsString((string) $this->app->make(WebsiteEndpoint::class)->key(), (string) json_encode($audit));

        $this->put(route('admin.settings.website'), ['address' => ''])->assertSessionHasNoErrors();
        self::assertNull($this->app->make(WebsiteEndpoint::class)->address());
        self::assertFalse($this->app->make(WebsiteEndpoint::class)->ready());
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    public function test_finishing_a_post_sends_a_signed_notice_and_saving_a_draft_sends_none(): void
    {
        Http::fake([self::HOOK => Http::response('', 204)]);
        $id = $this->draft('Pfarreifest');
        $editor = $this->account([Permission::ManageNews]);
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $editor->id));
        $this->drain();
        Http::assertNothingSent();

        $key = $this->connect();
        $other = $this->draft('Entwurf');
        self::assertNull($this->posts->change($other, new PostDraft('Entwurf 2', 'Lead', null, new PostMoment('2027-02-01', null), null, areas: [$this->area]), $editor->id));
        $this->drain();
        Http::assertNothingSent();

        self::assertNull($this->posts->change($id, new PostDraft('Pfarreifest am Sonntag', 'Alle sind eingeladen.', null, new PostMoment('2027-02-01', null), null, areas: [$this->area]), $editor->id));
        $delivery = $this->app->make(WebsiteDeliveries::class)->of(PublicIdentifiers::POST, $id);
        self::assertSame(WebsiteDeliveries::PENDING, $delivery?->state);
        $this->drain();
        Http::assertSentCount(1);
        Http::assertSent(function (SentRequest $request) use ($id, $key): bool {
            $body = $request->body();
            self::assertSame('POST', $request->method());
            self::assertSame(self::HOOK, $request->url());
            self::assertSame(['kind' => 'post', 'id' => $this->app->make(PublicIdentifiers::class)->of(PublicIdentifiers::POST, $id), 'changedAt' => '2027-03-01T08:00:00+00:00'], json_decode($body, true));
            self::assertSame(['sha256='.hash_hmac('sha256', $body, $key)], $request->header(SendWebsiteNotice::SIGNATURE));

            return true;
        });
        $delivery = $this->app->make(WebsiteDeliveries::class)->of(PublicIdentifiers::POST, $id);
        self::assertSame([WebsiteDeliveries::DELIVERED, 1, null], [$delivery?->state, $delivery?->attempts, $delivery?->reason]);
        $this->actingAs($editor)->get(route('posts.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('post.delivery', ['state' => 'delivered', 'attemptedAt' => (new DateTimeImmutable('2027-03-01 08:00:00 UTC'))->getTimestamp(), 'reason' => null]));
        $this->get(route('posts.show', $other))->assertInertia(fn (Assert $page) => $page->where('post.delivery', null));

        // Back to draft: the website hears that the post left; removing it says so too.
        self::assertNull($this->posts->setStatus($id, PostStatus::Draft, $editor->id));
        self::assertTrue($this->posts->remove($id, $editor->id));
        self::assertTrue($this->posts->remove($other, $editor->id));
        $this->drain();
        Http::assertSentCount(3);
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    #[Requirement('INT-WEB-019')]
    public function test_a_failed_notice_shows_when_and_why_and_is_given_up_after_a_day(): void
    {
        $this->connect();
        Http::fake([self::HOOK => Http::response('busy', 503)]);
        $id = $this->draft('Pfarreifest');
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->account([])->id));
        $this->drain();
        $delivery = $this->app->make(WebsiteDeliveries::class)->of(PublicIdentifiers::POST, $id);
        self::assertSame([WebsiteDeliveries::FAILED, 1, 'HTTP 503'], [$delivery?->state, $delivery?->attempts, $delivery?->reason]);
        self::assertSame(array_sum(SendWebsiteNotice::DELAYS) > 20 * 3600, true, 'The attempts spread over about a day.');
        self::assertCount((new SendWebsiteNotice('post', $id, ''))->tries - 1, (new SendWebsiteNotice('post', $id, ''))->backoff());

        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('website.records', [[
            'kind' => 'post', 'title' => 'Pfarreifest', 'areas' => ['Pfarrei'], 'state' => 'failed',
            'attemptedAt' => (new DateTimeImmutable('2027-03-01 08:00:00 UTC'))->getTimestamp(), 'reason' => 'HTTP 503',
        ]]));

        Http::fake(static fn () => throw new ConnectionException('refused'));
        $job = new SendWebsiteNotice(PublicIdentifiers::POST, $id, '2027-03-01T08:00:00+00:00');
        try {
            $this->app->call([$job, 'handle']);
            self::fail('A failed attempt is thrown, so that the queue tries again.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('connection_failed', $error->getMessage());
        }
        self::assertSame('connection_failed', $this->app->make(WebsiteDeliveries::class)->of(PublicIdentifiers::POST, $id)?->reason);
        $job->failed(null);
        self::assertSame(WebsiteDeliveries::GIVEN_UP, $this->app->make(WebsiteDeliveries::class)->of(PublicIdentifiers::POST, $id)?->state);

        // Without an address or a key a waiting notice sends nothing.
        $this->put(route('admin.settings.website'), ['address' => '']);
        Http::fake();
        $this->app->call([new SendWebsiteNotice(PublicIdentifiers::POST, $id, ''), 'handle']);
        Http::assertNothingSent();
    }

    #[Requirement('FR-PUB-060')]
    #[Requirement('INT-WEB-002')]
    #[Requirement('INT-WEB-019')]
    public function test_a_published_booking_announces_its_changes_and_the_status_lists_it_with_its_areas(): void
    {
        $this->connect();
        Http::fake([self::HOOK => Http::response('', 200)]);
        $owner = $this->account([Permission::CreateBookings, Permission::EditAllBookings]);
        $bookings = $this->app->make(Bookings::class);
        $organizer = $this->app->make(People::class)->register('Eva', 'Muster', null);
        $draft = fn (string $title, bool $web, array $areas): BookingDraft => new BookingDraft(
            kind: BookingKind::Event, title: $title, start: '2027-03-20 10:00', end: '2027-03-20 12:00', status: EventStatus::Confirmed,
            organizer: $organizer, parishes: [$this->parish], publishWebsite: $web, publicationAreas: $areas,
        );
        $published = $bookings->create($draft('Chorkonzert', true, [$this->area]), $owner->id);
        $internal = $bookings->create($draft('Sitzung', false, []), $owner->id);
        self::assertIsInt($published);
        self::assertIsInt($internal);
        $this->drain();
        Http::assertSentCount(1);
        Http::assertSent(fn (SentRequest $request): bool => json_decode($request->body(), true)['kind'] === 'booking');
        self::assertNull($this->app->make(WebsiteDeliveries::class)->of(PublicIdentifiers::BOOKING, $internal));

        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('website.records.0.kind', 'booking')
            ->where('website.records.0.title', 'Chorkonzert')
            ->where('website.records.0.areas', ['Pfarrei'])
            ->where('website.records.0.state', 'delivered')
            ->has('website.records', 1));

        // Taken off the website: one more notice, then the booking is no longer listed.
        self::assertNull($bookings->update($published, $draft('Chorkonzert', false, [$this->area]), $owner->id));
        $this->drain();
        Http::assertSentCount(2);
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('website.records', []));
    }
}
