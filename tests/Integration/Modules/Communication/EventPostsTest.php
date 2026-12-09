<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Communication;

use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\EventEndMode;
use App\Modules\Communication\Contracts\EventStartMode;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\Communication\Domain\EventPeriods;
use App\Modules\Communication\Infrastructure\EventPostFollower;
use App\Modules\Communication\Infrastructure\EventPosts;
use App\Modules\Communication\Infrastructure\PostTable;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Event posts: created from a booking, with a period derived from it that follows it (FR-PUB-034 to FR-PUB-042, ADR-0099 item 13). */
#[CoversClass(EventPosts::class)]
#[CoversClass(EventPostFollower::class)]
#[CoversClass(PostTable::class)]
#[UsesClass(EventPeriods::class)]
final class EventPostsTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private Bookings $bookings;

    private NewsPosts $posts;

    private int $editor;

    private int $parish;

    private int $person;

    private int $made = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->clock = new FrozenClock(new DateTimeImmutable('2027-03-01 08:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->bookings = $this->app->make(Bookings::class);
        $this->posts = $this->app->make(NewsPosts::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $this->person = $this->app->make(People::class)->register('Eva', 'Editor', null);
        $this->editor = AccountFactory::new()->create(['person_id' => $this->person])->id;
        $this->app->make(Permissions::class)->replace($this->editor, [new Grant(Permission::CreateBookings), new Grant(Permission::EditAllBookings), new Grant(Permission::ManageNews)]);
    }

    /** A confirmed event on the Sunday the clocks go forward, at 10:00 in Zurich. */
    private function booking(string $description = 'Der Chor singt Werke von Bach. Alle sind willkommen.', string $start = '2027-03-28 10:00'): int
    {
        $id = $this->bookings->create(new BookingDraft(
            kind: BookingKind::Event,
            title: $this->made++ === 0 ? 'Chorkonzert' : 'Chorkonzert '.$this->made,
            start: $start,
            end: substr($start, 0, 11).'12:00',
            description: $description,
            status: EventStatus::Confirmed,
            organizer: $this->person,
            parishes: [$this->parish],
        ), $this->editor);
        self::assertIsInt($id);
        $this->drain();

        return $id;
    }

    private function drain(): void
    {
        $this->app->make(Drain::class)->run();
    }

    private function draft(EventTiming $timing, string $title = '', string $lead = ''): PostDraft
    {
        return new PostDraft($title, $lead, null, new PostMoment('2000-01-01', null), null, timing: $timing);
    }

    private static function relative(int $days = -7): EventTiming
    {
        return new EventTiming(EventStartMode::RelativeToBooking, EventEndMode::BookingStart, offsetDays: $days);
    }

    private function event(int $booking, EventTiming $timing, string $title = '', string $lead = ''): int
    {
        $id = $this->posts->addEventPost($booking, $this->draft($timing, $title, $lead), $this->editor);
        self::assertIsInt($id);

        return $id;
    }

    private function stored(int $id): NewsPost
    {
        $post = $this->posts->find($id);
        self::assertNotNull($post);

        return $post;
    }

    private static function at(DateTimeImmutable $instant): string
    {
        return $instant->format('Y-m-d H:i');
    }

    #[Requirement('FR-PUB-034')]
    #[Requirement('FR-PUB-035')]
    #[Requirement('FR-PUB-042')]
    public function test_an_event_post_of_a_booking_takes_its_title_and_lead_until_it_has_its_own(): void
    {
        $booking = $this->booking();
        $id = $this->event($booking, self::relative());
        $post = $this->stored($id);

        self::assertSame(['Chorkonzert', 'Der Chor singt Werke von Bach. Alle sind willkommen.', PostStatus::Draft], [$post->title, $post->lead, $post->status]);
        self::assertSame([$booking, '', ''], [$post->event?->booking, $post->event?->title, $post->event?->lead]);
        self::assertSame($id, $this->posts->eventPostOf($booking));
        self::assertSame(PostProblem::EventPostExists, $this->posts->addEventPost($booking, $this->draft(self::relative()), $this->editor));
        self::assertSame(PostProblem::BookingNotFound, $this->posts->addEventPost(999, $this->draft(self::relative()), $this->editor));

        // A title and lead of the post are never replaced; the description is cut for a lead.
        self::assertNull($this->posts->change($id, $this->draft(self::relative(), 'Konzert am Sonntag', 'Eigener Lead'), $this->editor));
        self::assertSame(['Konzert am Sonntag', 'Eigener Lead'], [$this->stored($id)->title, $this->stored($id)->lead]);
        $long = $this->event($this->booking(str_repeat('Wort ', 100)), self::relative());
        self::assertSame(EventPeriods::LEAD_FROM_DESCRIPTION, mb_strlen($this->stored($long)->lead) + 1, 'The first 300 characters, without the trailing space.');

        // Removing the event post lets the booking have a new one; an ordinary post may name it too.
        self::assertTrue($this->posts->remove($id, $this->editor));
        self::assertNull($this->posts->eventPostOf($booking));
        $this->event($booking, self::relative());
    }

    #[Requirement('FR-PUB-036')]
    #[Requirement('FR-PUB-037')]
    public function test_the_period_is_derived_from_the_modes_and_the_booking_across_the_clock_change(): void
    {
        $booking = $this->booking();
        $id = $this->event($booking, self::relative(-1));
        $post = $this->stored($id);
        // The booking starts at 10:00 summer time (08:00 UTC); a day earlier is 10:00 winter time (09:00 UTC).
        self::assertSame(['2027-03-27 09:00', '2027-03-28 08:00'], [self::at($post->startsAt), self::at($post->endsAt)]);
        self::assertEquals([new PostMoment('2027-03-27', '10:00'), new PostMoment('2027-03-28', '10:00')], [$post->start, $post->end]);

        self::assertNull($this->posts->change($id, $this->draft(new EventTiming(EventStartMode::Fixed, EventEndMode::Fixed, new PostMoment('2027-03-20', null), end: new PostMoment('2027-03-29', null))), $this->editor));
        $post = $this->stored($id);
        self::assertSame(['2027-03-19 23:00', '2027-03-29 22:00'], [self::at($post->startsAt), self::at($post->endsAt)]);
        self::assertSame(EventStartMode::Fixed, $post->event?->timing->startMode);

        $refused = fn (EventTiming $timing): ?PostProblem => $this->posts->change($id, $this->draft($timing), $this->editor) instanceof PostProblem ? $this->posts->change($id, $this->draft($timing), $this->editor) : null;
        self::assertSame(PostProblem::RegistrationUnavailable, $refused(new EventTiming(EventStartMode::Immediate, EventEndMode::RegistrationDeadline)));
        self::assertSame(PostProblem::StartMissing, $refused(new EventTiming(EventStartMode::Fixed, EventEndMode::BookingStart)));
        self::assertSame(PostProblem::EndMissing, $refused(new EventTiming(EventStartMode::Immediate, EventEndMode::Fixed)));
        self::assertSame(PostProblem::EndBeforeStart, $refused(self::relative(2)));
        self::assertSame(PostProblem::OffsetOutOfRange, $refused(self::relative(-366)));
    }

    #[Requirement('FR-PUB-036')]
    public function test_an_immediate_start_is_the_moment_the_post_is_first_finished(): void
    {
        $id = $this->event($this->booking(), new EventTiming(EventStartMode::Immediate, EventEndMode::BookingStart));
        $this->clock->advance(new \DateInterval('P2D'));
        self::assertSame(PostState::Draft, $this->stored($id)->state);
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));
        self::assertSame(['2027-03-03 08:00', PostState::Published], [self::at($this->stored($id)->startsAt), $this->stored($id)->state]);

        $this->clock->advance(new \DateInterval('P1D'));
        self::assertNull($this->posts->setStatus($id, PostStatus::Draft, $this->editor));
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));
        self::assertSame('2027-03-03 08:00', self::at($this->stored($id)->startsAt), 'Only the first finish counts.');
    }

    #[Requirement('FR-PUB-039')]
    #[Requirement('FR-PUB-038')]
    public function test_a_moved_booking_moves_a_relative_period_and_editing_the_post_leaves_the_booking_alone(): void
    {
        $booking = $this->booking();
        $relative = $this->event($booking, self::relative(-7));
        $fixed = $this->event($this->booking(), new EventTiming(EventStartMode::Fixed, EventEndMode::BookingStart, new PostMoment('2027-03-10', '12:00')));
        $before = $this->bookings->find($booking);
        $notices = DB::table('change_notices')->count();

        self::assertNull($this->posts->change($relative, $this->draft(self::relative(-7), 'Eigener Titel'), $this->editor));
        self::assertEquals($before, $this->bookings->find($booking), 'Editing the post is no change of the booking.');
        $this->drain();
        self::assertSame($notices, DB::table('change_notices')->count(), 'Nor does it notify anyone.');

        $current = $this->bookings->find($booking);
        self::assertNotNull($current);
        $moved = new BookingDraft(kind: BookingKind::Event, title: 'Chorkonzert', start: '2027-04-04 17:00', end: '2027-04-04 19:00', status: EventStatus::Confirmed, organizer: $this->person, parishes: [$this->parish]);
        self::assertNull($this->bookings->update($booking, $moved, $this->editor));
        $this->drain();

        $post = $this->stored($relative);
        self::assertSame(['2027-03-28 15:00', '2027-04-04 15:00'], [self::at($post->startsAt), self::at($post->endsAt)]);
        self::assertSame([EventStartMode::RelativeToBooking, -7, 'Eigener Titel'], [$post->event?->timing->startMode, $post->event?->timing->offsetDays, $post->title]);
        self::assertSame('2027-03-10 11:00', self::at($this->stored($fixed)->startsAt), 'A fixed start does not move.');
    }

    #[Requirement('FR-REG-004')]
    public function test_the_registration_deadline_ends_an_event_post_and_moves_its_end(): void
    {
        $booking = $this->booking();
        $timing = new EventTiming(EventStartMode::Immediate, EventEndMode::RegistrationDeadline);
        $draft = fn (string $deadline): BookingDraft => new BookingDraft(kind: BookingKind::Event, title: 'Chorkonzert', start: '2027-03-28 10:00', end: '2027-03-28 12:00', status: EventStatus::Confirmed, organizer: $this->person, parishes: [$this->parish], registrationDeadline: $deadline);

        // Without the module, or without a deadline on the booking, the end is not offered (criterion 1).
        self::assertSame(PostProblem::RegistrationUnavailable, $this->posts->addEventPost($booking, $this->draft($timing), $this->editor));
        $this->app->make(OptionalModules::class)->set(OptionalModules::REGISTRATION, true);
        self::assertSame(PostProblem::RegistrationUnavailable, $this->posts->addEventPost($booking, $this->draft($timing), $this->editor));

        self::assertNull($this->bookings->update($booking, $draft('2027-03-20 18:00'), $this->editor));
        $this->drain();
        $post = $this->event($booking, $timing);
        // The post leaves public output at the deadline (criterion 2), 18:00 in Zurich.
        self::assertSame('2027-03-20 17:00', self::at($this->stored($post)->endsAt));

        // Moving the deadline moves the end (criterion 3).
        self::assertNull($this->bookings->update($booking, $draft('2027-03-25'), $this->editor));
        $this->drain();
        self::assertSame('2027-03-25 22:59', self::at($this->stored($post)->endsAt));
    }

    #[Requirement('FR-PUB-040')]
    public function test_a_duplicate_of_an_event_post_is_an_ordinary_draft_with_the_title_it_showed(): void
    {
        $booking = $this->booking();
        $id = $this->event($booking, self::relative());
        self::assertNull($this->posts->setStatus($id, PostStatus::Finished, $this->editor));
        $copy = $this->posts->duplicate($id, $this->editor);
        self::assertIsInt($copy);
        $duplicate = $this->stored($copy);

        self::assertSame([null, 'Chorkonzert', PostStatus::Draft], [$duplicate->event, $duplicate->title, $duplicate->status]);
        self::assertSame($id, $this->posts->eventPostOf($booking));
        self::assertNull($this->posts->change($copy, new PostDraft('Neu', 'Neu', null, $duplicate->start, $duplicate->end), $this->editor));
        self::assertSame('Chorkonzert', $this->stored($id)->title);
    }
}
