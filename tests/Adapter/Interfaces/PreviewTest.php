<?php

declare(strict_types=1);

namespace Tests\Adapter\Interfaces;

use App\Adapters\Interfaces\PublicWeb\PreviewController;
use App\Adapters\Interfaces\PublicWeb\PublishedFields;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Communication\Contracts\EventEndMode;
use App\Modules\Communication\Contracts\EventStartMode;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Publication\PublicationVersion;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/**
 * The preview of a record's public representation (ADR-0105 item 6). It is 1 March 2027 in Zurich;
 * the booking "Chorkonzert" is not marked for the website, and its event post is a draft whose
 * period starts in April.
 */
#[CoversClass(PreviewController::class)]
final class PreviewTest extends TestCase
{
    use TenantDatabases;

    private Bookings $bookings;

    private NewsPosts $posts;

    private int $owner;

    private int $booking;

    private int $post;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC')));
        $this->bookings = $this->app->make(Bookings::class);
        $this->posts = $this->app->make(NewsPosts::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $eva = $this->app->make(People::class)->register('Eva', 'Muster', 'eva@example.ch');
        $area = $this->app->make(BookingCatalogs::class)->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->owner = $this->account([Permission::CreateBookings, Permission::EditAllBookings, Permission::DeleteBookings, Permission::ManageNews])->id;
        $booking = $this->bookings->create(new BookingDraft(
            kind: BookingKind::Event,
            title: 'Chorkonzert',
            start: '2027-04-20 19:00',
            end: '2027-04-20 21:00',
            description: 'Alle sind willkommen.',
            internalRemarks: 'Schlüssel beim Sakristan',
            status: EventStatus::Confirmed,
            organizer: $eva,
            parishes: [$parish],
            publishWebsite: false,
            publicationAreas: [$area],
        ), $this->owner);
        self::assertIsInt($booking);
        $this->booking = $booking;
        $post = $this->posts->addEventPost($booking, new PostDraft('', 'Ein Abend mit dem Chor.', null, new PostMoment('2027-04-01', null), null, areas: [$area], timing: new EventTiming(EventStartMode::Fixed, EventEndMode::BookingStart, new PostMoment('2027-04-01', null))), $this->owner);
        self::assertIsInt($post);
        $this->post = $post;
        $this->app->make(Drain::class)->run();
    }

    /** @param list<Permission> $permissions */
    private function account(array $permissions): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, array_map(static fn (Permission $permission): Grant => new Grant($permission), $permissions));

        return $account;
    }

    #[Requirement('FR-PUB-050')]
    #[Requirement('INT-WEB-007')]
    public function test_an_editor_previews_an_unpublished_booking_as_public_output_would_write_it_and_nothing_is_published(): void
    {
        $version = $this->app->make(PublicationVersion::class)->current();
        Bus::fake();

        $response = $this->actingAs($this->account([Permission::CreateBookings, Permission::EditAllBookings]))->get(route('previews.booking', $this->booking));

        $expected = $this->app->make(PublishedFields::class)->booking($this->bookings->find($this->booking) ?? self::fail('no booking'));
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('preview/Preview')
            ->where('kind', 'booking')
            ->where('record', ['id' => $this->booking, 'title' => 'Chorkonzert'])
            ->where('fields', $expected));
        self::assertSame(['id', 'title', 'shortTitle', 'topic', 'description', 'start', 'end', 'location', 'areas', 'organizer', 'documents'], array_keys($expected));
        self::assertStringNotContainsString('Sakristan', (string) json_encode($response->viewData('page')));

        // Nothing changed: the flag stays off, no notice left, and public output does not know it.
        Bus::assertNothingDispatched();
        self::assertSame(0, DB::table('bookings')->where('id', $this->booking)->value('publish_website'));
        self::assertSame($version, $this->app->make(PublicationVersion::class)->current());
        $public = $this->app->make(PublicIdentifiers::class)->of(PublishedFields::BOOKING, $this->booking);
        $this->get('/public/v1/bookings/'.$public)->assertNotFound();
    }

    #[Requirement('INT-WEB-007')]
    public function test_a_news_manager_previews_a_draft_post_whose_period_has_not_started(): void
    {
        Bus::fake();

        $response = $this->actingAs($this->account([Permission::ManageNews]))->get(route('previews.post', $this->post));

        $post = $this->posts->find($this->post) ?? self::fail('no post');
        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('preview/Preview')
            ->where('kind', 'post')
            ->where('record.id', $this->post)
            ->where('fields', $this->app->make(PublishedFields::class)->post($post))
            ->where('fields.title', 'Chorkonzert')
            ->where('fields.event', null));
        Bus::assertNothingDispatched();
        self::assertSame('draft', DB::table('news_posts')->where('id', $this->post)->value('status'));
        $this->get('/public/v1/posts/'.$this->app->make(PublicIdentifiers::class)->of(PublishedFields::POST, $this->post))->assertNotFound();
    }

    #[Requirement('INT-WEB-007')]
    #[Requirement('FR-PUB-050')]
    public function test_only_editors_open_a_preview_and_public_output_never_reaches_it(): void
    {
        $reader = $this->account([]);
        $this->actingAs($reader)->get(route('previews.booking', $this->booking))->assertForbidden();
        $this->actingAs($reader)->get(route('previews.post', $this->post))->assertForbidden();
        $this->actingAs($this->account([Permission::ManageNews]))->get(route('previews.booking', $this->booking))->assertForbidden();
        $this->actingAs($this->account([Permission::CreateBookings, Permission::EditAllBookings]))->get(route('previews.post', $this->post))->assertForbidden();
        $this->actingAs($reader)->get(route('previews.booking', 999_999))->assertNotFound();
        $this->actingAs($reader)->get(route('previews.post', 999_999))->assertNotFound();
        self::assertTrue($this->bookings->delete($this->booking, $this->owner));
        $this->actingAs($this->account([Permission::CreateBookings, Permission::EditAllBookings]))->get(route('previews.booking', $this->booking))->assertNotFound();

        // Without a session there is no preview, and no route of public output leads to one.
        auth()->logout();
        $this->get(route('previews.booking', $this->booking))->assertRedirect(route('login'));
        self::assertSame([], array_values(array_filter(array_keys(app('router')->getRoutes()->getRoutesByName()), static fn (string $name): bool => str_starts_with($name, 'public.') && str_contains($name, 'preview'))));
    }
}
