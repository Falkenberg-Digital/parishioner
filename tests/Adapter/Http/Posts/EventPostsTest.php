<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Posts;

use App\Adapters\Http\Bookings\BookingsController;
use App\Adapters\Http\Posts\PostsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Event posts in the staff interface: written from the booking, by whoever may edit it and manage news (FR-PUB-034 to FR-PUB-042, ADR-0099 item 13). */
#[CoversClass(PostsController::class)]
#[CoversClass(BookingsController::class)]
final class EventPostsTest extends TestCase
{
    use TenantDatabases;

    private int $booking;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC')));
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $person = $this->app->make(People::class)->register('Eva', 'Editor', null);
        $owner = $this->account([Permission::CreateBookings, Permission::EditAllBookings]);
        $booking = $this->app->make(Bookings::class)->create(new BookingDraft(
            kind: BookingKind::Event,
            title: 'Chorkonzert',
            start: '2027-03-28 10:00',
            end: '2027-03-28 12:00',
            description: 'Der Chor singt Werke von Bach.',
            status: EventStatus::Confirmed,
            organizer: $person,
            parishes: [$parish],
        ), $owner->id);
        self::assertIsInt($booking);
        $this->booking = $booking;
    }

    /** @param list<Permission> $permissions */
    private function account(array $permissions = []): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, array_map(static fn (Permission $permission): Grant => new Grant($permission), $permissions));

        return $account;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function form(array $changes = []): array
    {
        return ['title' => '', 'lead' => '', 'author' => '', 'start_mode' => 'relative_to_booking', 'offset_days' => '-14', 'end_mode' => 'booking_start', ...$changes];
    }

    #[Requirement('FR-PUB-041')]
    public function test_only_an_account_that_may_edit_the_booking_and_manage_news_writes_its_event_post(): void
    {
        $this->actingAs($this->account([Permission::EditAllBookings]));
        $this->get(route('bookings.show', $this->booking))->assertOk()->assertInertia(fn (Assert $page) => $page->where('eventPost', ['id' => null, 'may' => false]));
        $this->get(route('posts.event.create', $this->booking))->assertForbidden();
        $this->post(route('posts.event.store', $this->booking), self::form())->assertForbidden();

        $this->actingAs($this->account([Permission::ManageNews]));
        $this->get(route('bookings.show', $this->booking))->assertOk()->assertInertia(fn (Assert $page) => $page->where('eventPost.may', false));
        $this->get(route('posts.event.create', $this->booking))->assertForbidden();
        $this->post(route('posts.event.store', $this->booking), self::form())->assertForbidden();

        $this->actingAs($this->account([Permission::EditAllBookings, Permission::ManageNews]));
        $this->get(route('bookings.show', $this->booking))->assertOk()->assertInertia(fn (Assert $page) => $page->where('eventPost', ['id' => null, 'may' => true]));
        $this->get(route('posts.event.create', 999_999))->assertForbidden();
    }

    #[Requirement('FR-PUB-034')]
    #[Requirement('FR-PUB-035')]
    #[Requirement('FR-PUB-036')]
    #[Requirement('FR-PUB-042')]
    public function test_an_editor_writes_the_event_post_from_the_booking_and_a_second_leads_to_the_first(): void
    {
        $editor = $this->account([Permission::EditAllBookings, Permission::ManageNews]);
        $this->actingAs($editor);
        $this->get(route('posts.event.create', $this->booking))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('posts/PostForm')
            ->where('post', null)
            ->where('event.booking.title', 'Chorkonzert')
            ->where('event.standIns', ['title' => 'Chorkonzert', 'lead' => 'Der Chor singt Werke von Bach.'])
            ->where('event.start_mode', 'immediate')
            ->where('startModes', ['immediate', 'fixed', 'relative_to_booking'])
            // The registration deadline is offered only with the module and a deadline (FR-REG-004 criterion 1).
            ->where('endModes', ['booking_start', 'fixed']));

        $this->post(route('posts.event.store', $this->booking), self::form(['start_mode' => 'fixed']))->assertSessionHasErrors('start_mode');
        $this->post(route('posts.event.store', $this->booking), self::form(['end_mode' => 'registration_deadline']))->assertSessionHasErrors('end_mode');
        $this->post(route('posts.event.store', $this->booking), self::form(['start_date' => '2027-02-30']))->assertSessionHasErrors('start_date');
        $this->post(route('posts.event.store', $this->booking), self::form())->assertSessionHasNoErrors()->assertRedirect();
        $id = $this->app->make(NewsPosts::class)->eventPostOf($this->booking);
        self::assertIsInt($id);

        $this->get(route('posts.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('post.title', 'Chorkonzert')
            ->where('post.lead', 'Der Chor singt Werke von Bach.')
            ->where('post.event.booking', $this->booking)
            ->where('post.event.title', 'Chorkonzert')
            ->where('canManage', true));
        $this->get(route('posts.edit', $id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('post.title', '')
            ->where('post.lead', '')
            ->where('event.start_mode', 'relative_to_booking')
            ->where('event.offset_days', -14)
            ->where('event.end_mode', 'booking_start'));
        $this->get(route('bookings.show', $this->booking))->assertInertia(fn (Assert $page) => $page->where('eventPost', ['id' => $id, 'may' => true]));
        $this->get(route('posts.event.create', $this->booking))->assertRedirect(route('posts.edit', $id));
        $this->post(route('posts.event.store', $this->booking), self::form())->assertSessionHasErrors('booking');

        $this->put(route('posts.update', $id), self::form(['title' => 'Bach am Sonntag', 'start_mode' => 'fixed', 'start_date' => '2027-03-10', 'end_mode' => 'fixed', 'end_date' => '2027-03-27']))->assertSessionHasNoErrors();
        $this->get(route('posts.show', $id))->assertInertia(fn (Assert $page) => $page->where('post.title', 'Bach am Sonntag'));
        // An event post is saved with its modes, never with a bare period.
        $this->put(route('posts.update', $id), ['title' => 'x', 'lead' => 'y', 'start_date' => '2027-03-10'])->assertSessionHasErrors(['start_mode', 'end_mode']);
    }

    #[Requirement('FR-PUB-041')]
    public function test_manage_news_alone_reads_but_does_not_change_an_event_post(): void
    {
        $this->actingAs($this->account([Permission::EditAllBookings, Permission::ManageNews]));
        $this->post(route('posts.event.store', $this->booking), self::form())->assertSessionHasNoErrors();
        $id = $this->app->make(NewsPosts::class)->eventPostOf($this->booking);
        self::assertIsInt($id);

        $this->actingAs($this->account([Permission::ManageNews]));
        $this->get(route('posts.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->get(route('posts.edit', $id))->assertForbidden();
        $this->put(route('posts.update', $id), self::form(['title' => 'Anders']))->assertForbidden();
        $this->put(route('posts.status', $id), ['status' => 'finished'])->assertForbidden();
        $this->delete(route('posts.destroy', $id))->assertForbidden();
        // An ordinary post takes no event modes.
        $this->post(route('posts.store'), ['title' => 'a', 'lead' => 'b', 'start_date' => '2027-03-02', 'start_mode' => 'immediate'])->assertSessionHasErrors('start_mode');
    }
}
