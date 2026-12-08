<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Notices;

use App\Adapters\Http\Administration\NoticeScheduleController;
use App\Adapters\Http\Notices\InboxController;
use App\Adapters\Http\Notices\ReleaseNotesController;
use App\Adapters\Http\Settings\NoticeSettingsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Modules\Communication\Infrastructure\NoticeTable;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The message inbox, the settings of notices and the release notes (ADR-0096 items 6, 7, 8, 10, 11 and 14). */
#[CoversClass(InboxController::class)]
#[CoversClass(NoticeSettingsController::class)]
#[CoversClass(NoticeScheduleController::class)]
#[CoversClass(ReleaseNotesController::class)]
final class NoticesTest extends TestCase
{
    use TenantDatabases;

    private Account $anna;

    private Account $beat;

    private Account $editor;

    private int $annaPerson;

    private int $beatPerson;

    private int $parish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-08 04:00:00 UTC')));
        $this->annaPerson = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster'])->id;
        $this->beatPerson = PersonFactory::new()->create(['first_name' => 'Beat', 'last_name' => 'Beispiel'])->id;
        $this->anna = AccountFactory::new()->withTwoFactor()->create(['person_id' => $this->annaPerson]);
        $this->beat = AccountFactory::new()->withTwoFactor()->create(['person_id' => $this->beatPerson]);
        $this->editor = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($this->editor->id, [
            new Grant(Permission::CreateBookings),
            new Grant(Permission::EditAllBookings),
            new Grant(Permission::AdministerTenant),
        ]);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
    }

    private function booking(string $title): int
    {
        $id = $this->app->make(Bookings::class)->create(new BookingDraft(
            kind: BookingKind::Event,
            title: $title,
            start: '2027-03-21 10:00',
            end: '2027-03-21 11:30',
            status: EventStatus::Confirmed,
            organizer: $this->annaPerson,
            contributors: [$this->beatPerson],
            parishes: [$this->parish],
        ), $this->editor->id);
        self::assertIsInt($id);

        return $id;
    }

    private function change(int $id, string $title): void
    {
        self::assertNull($this->app->make(Bookings::class)->update($id, new BookingDraft(
            kind: BookingKind::Event,
            title: $title,
            start: '2027-03-21 10:00',
            end: '2027-03-21 11:30',
            status: EventStatus::Confirmed,
            organizer: $this->annaPerson,
            contributors: [$this->beatPerson],
            parishes: [$this->parish],
        ), $this->editor->id));
    }

    private function drain(): void
    {
        $this->app->make(Drain::class)->run();
    }

    #[Requirement('FR-NTF-012')]
    #[Requirement('FR-NTF-013')]
    #[Requirement('FR-NTF-024')]
    public function test_the_inbox_groups_the_notices_by_booking_newest_first_and_counts_the_unread_ones(): void
    {
        $this->actingAs($this->anna)->get(route('inbox.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Inbox')
            ->where('groups', [])
            ->where('unread', 0)
            ->where('waiting.notices', 0));

        $first = $this->booking('Chorprobe');
        $second = $this->booking('Sitzung');
        $this->change($first, 'Hauptprobe');
        $this->drain();

        $this->get(route('inbox.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('unread', 3)
            ->where('waiting.notices', 3)
            ->has('groups', 2)
            ->where('groups.0.booking', $first)
            ->where('groups.0.title', 'Hauptprobe')
            ->where('groups.0.notices.0.summary', fn (string $summary): bool => str_starts_with($summary, __('notices.change_by.changed', ['who' => ''])))
            ->where('groups.0.notices.0.lines', [__('notices.line', ['label' => __('bookings.field.title'), 'value' => 'Hauptprobe'])])
            ->where('groups.0.notices.0.read', false)
            ->has('groups.0.notices', 2)
            ->where('groups.1.booking', $second)
            ->has('groups.1.notices', 1));
    }

    #[Requirement('FR-NTF-014')]
    #[Requirement('FR-NTF-022')]
    #[Requirement('FR-NTF-023')]
    #[Requirement('FR-NTF-021')]
    public function test_viewing_a_notice_marks_it_read_for_its_reader_alone(): void
    {
        $id = $this->booking('Chorprobe');
        $this->drain();
        $notices = $this->app->make(Notices::class);
        $mine = $notices->inbox($this->anna->id)[0]->id;
        $theirs = $notices->inbox($this->beat->id)[0]->id;

        $this->actingAs($this->anna)->get(route('inbox.show', $mine))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('inbox/Notice')
            ->where('booking', $id)
            ->where('title', 'Chorprobe')
            ->where('notice.read', true)
            // The count of the navigation is read after the notice was marked.
            ->where('waiting.notices', 0));
        self::assertSame(route('inbox.show', $mine), url("/inbox/{$mine}"));
        $this->get(route('inbox.index'))->assertInertia(fn (Assert $page) => $page->where('groups.0.notices.0.read', true)->where('unread', 0));
        $this->get(route('inbox.show', $theirs))->assertNotFound();
        self::assertSame(1, $notices->unread($this->beat->id));
    }

    #[Requirement('FR-NTF-023')]
    public function test_a_notice_of_a_booking_the_reader_may_no_longer_read_says_so(): void
    {
        $id = $this->booking('Chorprobe');
        $this->drain();
        DB::table('bookings')->where('id', $id)->update(['deleted_at' => '2026-12-08 04:00:00']);
        $mine = $this->app->make(Notices::class)->inbox($this->anna->id)[0]->id;

        $this->actingAs($this->anna)->get(route('inbox.show', $mine))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('title', null)
            ->where('notice.lines', []));
        $this->get(route('inbox.index'))->assertInertia(fn (Assert $page) => $page->where('groups.0.title', null));
    }

    #[Requirement('FR-NTF-015')]
    #[Requirement('FR-NTF-016')]
    public function test_a_user_deletes_a_notice_or_all_of_a_booking_from_their_own_inbox_only(): void
    {
        $id = $this->booking('Chorprobe');
        $this->change($id, 'Probe');
        $this->drain();
        $notices = $this->app->make(Notices::class);
        $mine = $notices->inbox($this->anna->id)[0]->id;
        $theirs = $notices->inbox($this->beat->id)[0]->id;
        $this->actingAs($this->anna);

        $this->delete(route('inbox.destroy', $theirs))->assertNotFound();
        $this->delete(route('inbox.destroy', $mine))->assertRedirect(route('inbox.index'))->assertInertiaFlash('toast.message', __('notices.deleted'));
        $this->delete(route('inbox.destroy', $mine))->assertNotFound();
        self::assertCount(1, $notices->inbox($this->anna->id));
        $this->delete(route('inbox.destroy-booking', $id))->assertRedirect(route('inbox.index'))->assertInertiaFlash('toast.message', __('notices.booking_deleted'));
        $this->delete(route('inbox.destroy-booking', $id))->assertNotFound();
        self::assertSame([], $notices->inbox($this->anna->id));
        self::assertCount(2, $notices->inbox($this->beat->id));
    }

    #[Requirement('FR-NTF-020')]
    public function test_a_user_has_the_notices_of_the_last_thirty_days_written_again(): void
    {
        $id = $this->booking('Chorprobe');
        $this->drain();
        $this->app->make(Notices::class)->deleteBooking($id, $this->anna->id);

        $this->actingAs($this->anna)->post(route('inbox.rebuild'))->assertRedirect(route('inbox.index'))
            ->assertInertiaFlash('toast.message', trans_choice('notices.rebuilt', 1, ['count' => 1]));
        self::assertSame(1, DB::table(NoticeTable::TABLE)->where('account_id', $this->anna->id)->count());
        self::assertEquals($this->anna->id, DB::table('audit_records')->where('action', 'notices.rebuilt')->value('actor_account_id'));
    }

    #[Requirement('FR-USR-013')]
    #[Requirement('FR-USR-014')]
    #[Requirement('FR-USR-015')]
    #[Requirement('FR-NTF-008')]
    #[Requirement('NFR-PRIV-011')]
    public function test_a_user_sets_how_they_receive_notices_and_is_told_when_the_digest_has_no_address(): void
    {
        DB::table('person_emails')->where('person_id', $this->annaPerson)->delete();
        $this->actingAs($this->anna)->get(route('notice-settings.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/Notices')
            ->where('inApp', true)
            ->where('digest', false)
            ->where('alternativeEmail', null)
            ->where('noAddress', false));

        $this->put(route('notice-settings.update'), ['in_app' => '1', 'digest' => '1', 'alternative_email' => 'kein Mail'])
            ->assertSessionHasErrors(['alternative_email' => __('notices.problem.invalid_email')]);
        $this->put(route('notice-settings.update'), ['digest' => '1', 'alternative_email' => ''])
            ->assertRedirect(route('notice-settings.edit'))->assertInertiaFlash('toast.message', __('notices.settings.saved'));
        $this->get(route('notice-settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('inApp', false)
            ->where('digest', true)
            ->where('noAddress', true));

        $this->put(route('notice-settings.update'), ['in_app' => '1', 'digest' => '1', 'alternative_email' => ' anna@example.org '])->assertRedirect();
        $this->get(route('notice-settings.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('inApp', true)
            ->where('alternativeEmail', 'anna@example.org')
            ->where('noAddress', false));
        // Every account has its own settings.
        $this->actingAs($this->beat)->get(route('notice-settings.edit'))->assertInertia(fn (Assert $page) => $page->where('digest', false));
    }

    #[Requirement('FR-NTF-010')]
    #[Requirement('FR-NTF-017')]
    public function test_an_administrator_sets_the_digest_time_and_the_age_of_notices(): void
    {
        $this->actingAs($this->anna)->put(route('admin.settings.notices'), ['digest_time' => '06:30'])->assertForbidden();
        $this->actingAs($this->editor);

        $this->get(route('admin.settings.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('notices', ['digestTime' => '07:00', 'maxAge' => null, 'maxAgeLimit' => 3650]));
        $this->put(route('admin.settings.notices'), ['digest_time' => '7 Uhr', 'max_age' => '0'])->assertSessionHasErrors(['digest_time', 'max_age']);
        $this->put(route('admin.settings.notices'), ['digest_time' => '06:30', 'max_age' => '90'])
            ->assertRedirect(route('admin.settings.edit'))->assertInertiaFlash('toast.message', __('admin.settings.saved'));
        $schedule = $this->app->make(NoticeSchedule::class);
        self::assertSame(['06:30', 90], [$schedule->digestTime(), $schedule->maxAge()]);
        $this->put(route('admin.settings.notices'), ['digest_time' => '06:30', 'max_age' => ''])->assertRedirect();
        self::assertNull($schedule->maxAge());
    }

    #[Requirement('FR-NTF-026')]
    #[Requirement('FR-NTF-027')]
    #[Requirement('FR-NTF-028')]
    public function test_the_release_notes_are_newest_first_and_marked_new_until_seen(): void
    {
        $this->actingAs($this->anna)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('waiting.releaseNotes', 3));
        $this->get(route('release-notes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('release-notes/ReleaseNotes')
            ->has('notes', 3)
            ->where('notes.0.key', 'notices')
            ->where('notes.0.title', __('release_notes.notices.title'))
            ->where('notes.0.summary', __('release_notes.notices.summary'))
            ->where('notes.0.date', '2026-12-08')
            ->where('notes.0.new', true)
            ->where('notes.2.date', '2026-12-07'));
        $this->get(route('release-notes.index'))->assertInertia(fn (Assert $page) => $page
            ->where('notes.0.new', false)
            ->where('waiting.releaseNotes', 0));
        $this->get(route('release-notes.show', 'notices'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('release-notes/ReleaseNote')
            ->where('note.details', __('release_notes.notices.details')));
        $this->get(route('release-notes.show', 'unknown'))->assertNotFound();
        // Seen by one account only.
        $this->actingAs($this->beat)->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('waiting.releaseNotes', 3));
    }

    #[Requirement('FR-NTF-028')]
    #[Requirement('FR-NTF-029')]
    public function test_release_notes_are_product_content_that_no_tenant_account_can_change(): void
    {
        $routes = array_filter(Route::getRoutes()->getRoutes(), static fn ($route): bool => str_starts_with($route->uri(), 'release-notes'));
        self::assertCount(2, $routes);
        foreach ($routes as $route) {
            self::assertSame(['GET', 'HEAD'], $route->methods());
        }
        // A tenant keeps only what each account has seen, never a note.
        self::assertSame(['account_id', 'seen_through'], Schema::getColumnListing('release_note_views'));
        $this->actingAs($this->editor)->post('/release-notes', ['key' => 'notices'])->assertMethodNotAllowed();
        $this->put(route('release-notes.show', 'notices'))->assertMethodNotAllowed();
    }
}
