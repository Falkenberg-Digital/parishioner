<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Communication;

use App\Adapters\Http\Notices\NoticeText;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Parishes;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Communication\Contracts\NoticePreferences;
use App\Modules\Communication\Contracts\NoticeProblem;
use App\Modules\Communication\Contracts\Notices;
use App\Modules\Communication\Contracts\NoticeSchedule;
use App\Modules\Communication\Contracts\NoticeSettings;
use App\Modules\Communication\Domain\NoticeRules;
use App\Modules\Communication\Infrastructure\DigestMail;
use App\Modules\Communication\Infrastructure\DigestTask;
use App\Modules\Communication\Infrastructure\NoticePreferenceTable;
use App\Modules\Communication\Infrastructure\NoticeRetention;
use App\Modules\Communication\Infrastructure\NoticeScheduleSettings;
use App\Modules\Communication\Infrastructure\NoticeTable;
use App\Modules\Communication\Infrastructure\SendDigest;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingChange;
use App\Modules\Scheduling\Contracts\BookingChangeKind;
use App\Modules\Scheduling\Contracts\BookingDraft;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Change notices from booking change events, their settings, the digest and retention (ADR-0096). */
#[CoversClass(NoticeTable::class)]
#[CoversClass(NoticeRules::class)]
#[CoversClass(NoticePreferenceTable::class)]
#[CoversClass(NoticeScheduleSettings::class)]
#[CoversClass(DigestTask::class)]
#[CoversClass(SendDigest::class)]
#[CoversClass(DigestMail::class)]
#[CoversClass(NoticeRetention::class)]
#[CoversClass(NoticeText::class)]
final class ChangeNoticesTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private Bookings $bookings;

    private int $parish;

    private int $anna;

    private int $beat;

    /** The account of the organizer. */
    private int $organizer;

    /** The account of a contributor without internal access. */
    private int $contributor;

    /** The account of a person not involved. */
    private int $outsider;

    /** The author, an editor of every booking who is a contributor too. */
    private int $editor;

    private int $editorPerson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07 09:00:00 UTC'));
        $this->app->instance(Clock::class, $this->clock);
        $this->bookings = $this->app->make(Bookings::class);
        $parish = $this->app->make(Parishes::class)->add('St. Martin', 'STM');
        self::assertIsInt($parish);
        $this->parish = $parish;
        $people = $this->app->make(People::class);
        $this->anna = $people->register('Anna', 'Muster', null);
        $this->beat = $people->register('Beat', 'Beispiel', null);
        $this->editorPerson = $people->register('Eva', 'Editor', null);
        $this->organizer = AccountFactory::new()->create(['person_id' => $this->anna])->id;
        $this->contributor = AccountFactory::new()->create(['person_id' => $this->beat])->id;
        $this->outsider = AccountFactory::new()->create()->id;
        $this->editor = AccountFactory::new()->create(['person_id' => $this->editorPerson])->id;
        $this->app->make(Permissions::class)->replace($this->editor, [
            new Grant(Permission::CreateBookings),
            new Grant(Permission::EditAllBookings),
            new Grant(Permission::DeleteBookings),
        ]);
    }

    /** @param array<string, mixed> $changes */
    private function draft(array $changes = []): BookingDraft
    {
        return new BookingDraft(...[
            'kind' => BookingKind::Event,
            'title' => 'Chorprobe',
            'start' => '2027-03-21 10:00',
            'end' => '2027-03-21 11:30',
            'status' => EventStatus::Confirmed,
            'organizer' => $this->anna,
            'contributors' => [$this->anna, $this->beat, $this->editorPerson],
            'parishes' => [$this->parish],
            ...$changes,
        ]);
    }

    private function booking(): int
    {
        $id = $this->bookings->create($this->draft(), $this->editor);
        self::assertIsInt($id);
        $this->drain();

        return $id;
    }

    private function at(string $instant): void
    {
        $this->clock->advance($this->clock->now()->diff(new DateTimeImmutable($instant)));
    }

    private function drain(): void
    {
        $this->app->make(Drain::class)->run();
    }

    private function notices(): Notices
    {
        return $this->app->make(Notices::class);
    }

    /** @return array<int, int> notices by account */
    private static function counts(): array
    {
        $counts = [];
        foreach (DB::table(NoticeTable::TABLE)->get(['account_id']) as $row) {
            self::assertIsNumeric($row->account_id);
            $counts[(int) $row->account_id] = ($counts[(int) $row->account_id] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }

    #[Requirement('FR-NTF-002')]
    #[Requirement('FR-NTF-005')]
    #[Requirement('FR-EVT-042')]
    #[Requirement('FR-NTF-018')]
    public function test_creating_a_booking_notifies_the_organizer_and_every_contributor_once(): void
    {
        $id = $this->booking();

        self::assertSame([$this->organizer => 1, $this->contributor => 1, $this->editor => 1], self::counts());
        $notice = $this->notices()->inbox($this->organizer)[0];
        self::assertSame([$id, 1, 'created', $this->editor, false], [$notice->booking, $notice->revision, $notice->change, $notice->author, $notice->read]);
        self::assertSame([], $this->notices()->inbox($this->outsider));
        self::assertSame('suppressed', DB::table(NoticeTable::TABLE)->where('account_id', $this->organizer)->value('digest_state'));
    }

    #[Requirement('FR-NTF-003')]
    #[Requirement('FR-NTF-019')]
    #[Requirement('FR-EVT-042')]
    public function test_each_save_is_one_notice_and_a_repeated_delivery_writes_none(): void
    {
        $id = $this->booking();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe', 'end' => '2027-03-21 12:00']), $this->editor));
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Hauptprobe', 'end' => '2027-03-21 12:00']), $this->editor));
        self::assertNotNull($this->bookings->update($id, $this->draft(['end' => '2027-03-21 09:00']), $this->editor));
        $this->drain();

        $inbox = $this->notices()->inbox($this->contributor);
        self::assertSame([3, 2, 1], array_map(static fn ($notice): int => $notice->revision, $inbox));
        self::assertSame(['title', 'end'], array_keys($inbox[1]->changes));
        self::assertSame('Probe', $inbox[1]->changes['title']);

        $repeat = new BookingChange($id, 2, BookingKind::Event, BookingChangeKind::Changed, ['title' => ['Chorprobe', 'Probe']], $this->editor, new DateTimeImmutable('2026-12-07 09:00:00 UTC'));
        $this->app->make(NoticeTable::class)->changed($repeat);
        self::assertCount(3, $this->notices()->inbox($this->contributor));
    }

    #[Requirement('FR-NTF-004')]
    #[Requirement('NFR-PRIV-010')]
    public function test_a_notice_holds_only_what_its_recipient_may_read(): void
    {
        $id = $this->booking();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe', 'internalRemarks' => 'Schlüssel beim Sigrist']), $this->editor));
        $this->drain();

        self::assertSame(['title' => 'Probe', 'internalRemarks' => 'Schlüssel beim Sigrist'], $this->notices()->inbox($this->editor)[0]->changes);
        self::assertSame(['title' => 'Probe'], $this->notices()->inbox($this->contributor)[0]->changes);
        self::assertStringNotContainsString('Sigrist', (string) DB::table(NoticeTable::TABLE)->where('account_id', $this->contributor)->value('changes'));
    }

    #[Requirement('NFR-PRIV-010')]
    #[Requirement('FR-NTF-023')]
    public function test_the_wording_names_the_changes_and_hides_a_booking_the_reader_may_no_longer_read(): void
    {
        $id = $this->booking();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe']), $this->editor));
        $this->drain();
        $wording = $this->app->make(NoticeText::class);

        $groups = $wording->grouped($this->notices()->inbox($this->contributor), $this->contributor);
        self::assertCount(1, $groups);
        self::assertSame('Probe', $groups[0]['title']);
        self::assertSame(['Title: Probe'], $groups[0]['notices'][0]['lines']);
        self::assertSame('Booking changed by Eva Editor', $groups[0]['notices'][0]['summary']);

        self::assertTrue($this->bookings->delete($id, $this->editor));
        $this->drain();
        $groups = $wording->grouped($this->notices()->inbox($this->contributor), $this->contributor);
        self::assertNull($groups[0]['title']);
        self::assertSame([[], [], []], array_map(static fn (array $notice): array => $notice['lines'], $groups[0]['notices']));
    }

    #[Requirement('FR-NTF-007')]
    #[Requirement('FR-USR-013')]
    #[Requirement('FR-USR-014')]
    #[Requirement('NFR-PRIV-011')]
    public function test_the_settings_decide_the_inbox_and_the_digest_from_the_next_change_on(): void
    {
        $preferences = $this->app->make(NoticePreferences::class);
        self::assertEquals(new NoticeSettings(true, false, null), $preferences->of($this->organizer));
        self::assertNull($preferences->save($this->organizer, new NoticeSettings(false, false)));
        self::assertNull($preferences->save($this->contributor, new NoticeSettings(false, true)));
        $id = $this->booking();

        self::assertArrayNotHasKey($this->organizer, self::counts());
        self::assertSame([], $this->notices()->inbox($this->contributor));
        self::assertSame('pending', DB::table(NoticeTable::TABLE)->where('account_id', $this->contributor)->value('digest_state'));

        self::assertNull($preferences->save($this->organizer, new NoticeSettings(true, false)));
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe']), $this->editor));
        $this->drain();
        self::assertCount(1, $this->notices()->inbox($this->organizer));
        self::assertSame(1, DB::table('audit_records')->where('action', 'notices.settings_saved')->where('subject_id', (string) $this->contributor)->count());
    }

    #[Requirement('FR-NTF-021')]
    public function test_an_inactive_account_gets_no_notice(): void
    {
        DB::table('accounts')->where('id', $this->contributor)->update(['status' => AccountStatus::Deactivated->value]);

        $this->booking();

        self::assertArrayNotHasKey($this->contributor, self::counts());
    }

    #[Requirement('FR-BKG-024')]
    public function test_an_approval_change_notifies_the_organizer_only_and_a_conflict_nobody(): void
    {
        $id = $this->booking();
        DB::table(NoticeTable::TABLE)->delete();
        $table = $this->app->make(NoticeTable::class);

        $table->changed(new BookingChange($id, 7, BookingKind::Event, BookingChangeKind::Approval, ['roomApproval' => ['not_approved', 'approved']], $this->editor, $this->clock->now()));
        $table->changed(new BookingChange($id, 8, BookingKind::Event, BookingChangeKind::Conflict, [], null, $this->clock->now()));

        self::assertSame([$this->organizer => 1], self::counts());
    }

    #[Requirement('FR-NTF-014')]
    #[Requirement('FR-NTF-015')]
    #[Requirement('FR-NTF-016')]
    #[Requirement('FR-NTF-013')]
    public function test_reading_and_deleting_touch_the_readers_own_notices_only(): void
    {
        $id = $this->booking();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe']), $this->editor));
        $this->drain();
        $notices = $this->notices();
        $mine = $notices->inbox($this->organizer)[0]->id;

        self::assertNull($notices->find($mine, $this->contributor));
        $notices->markRead($mine, $this->contributor);
        self::assertFalse($notices->delete($mine, $this->contributor));
        self::assertSame(2, $notices->unread($this->organizer));

        $notices->markRead($mine, $this->organizer);
        self::assertSame(1, $notices->unread($this->organizer));
        self::assertTrue($notices->inbox($this->organizer)[0]->read);
        self::assertSame(2, $notices->unread($this->contributor));

        self::assertTrue($notices->delete($mine, $this->organizer));
        self::assertCount(1, $notices->inbox($this->organizer));
        self::assertSame(1, $notices->deleteBooking($id, $this->organizer));
        self::assertSame([], $notices->inbox($this->organizer));
        self::assertCount(2, $notices->inbox($this->contributor));
        self::assertNotNull($this->bookings->find($id));
    }

    #[Requirement('FR-NTF-020')]
    public function test_a_user_can_have_the_missing_notices_of_the_last_days_written_again(): void
    {
        $id = $this->booking();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe']), $this->editor));
        $this->drain();
        $notices = $this->notices();
        $notices->deleteBooking($id, $this->organizer);

        self::assertSame(2, $notices->rebuild($this->organizer, 30));
        self::assertSame(0, $notices->rebuild($this->organizer, 30));

        self::assertSame([2, 1], array_map(static fn ($notice): int => $notice->revision, $notices->inbox($this->organizer)));
        self::assertCount(2, $notices->inbox($this->contributor));
        self::assertSame(2, DB::table('audit_records')->where('action', 'notices.rebuilt')->where('subject_id', (string) $this->organizer)->count());
    }

    #[Requirement('FR-USR-015')]
    #[Requirement('FR-NTF-011')]
    public function test_the_digest_goes_to_the_alternative_address_else_to_the_primary_one(): void
    {
        $preferences = $this->app->make(NoticePreferences::class);
        self::assertNull($preferences->digestAddress($this->organizer));
        DB::table('person_emails')->insert(['person_id' => $this->anna, 'position' => 1, 'address' => 'anna@example.org']);
        self::assertSame('anna@example.org', $preferences->digestAddress($this->organizer));

        self::assertSame(NoticeProblem::InvalidEmail, $preferences->save($this->organizer, new NoticeSettings(true, true, 'not an address')));
        self::assertSame(NoticeProblem::InvalidEmail, $preferences->save($this->organizer, new NoticeSettings(true, true, str_repeat('a', 250).'@example.org')));
        self::assertNull($preferences->save($this->organizer, new NoticeSettings(true, true, 'privat@example.org')));
        self::assertSame('privat@example.org', $preferences->digestAddress($this->organizer));
        self::assertNull($preferences->save($this->organizer, new NoticeSettings(true, true, null)));
        self::assertSame('anna@example.org', $preferences->digestAddress($this->organizer));
        self::assertStringNotContainsString('privat@', DB::table('audit_records')->where('action', 'notices.settings_saved')->get(['before', 'after'])->toJson());
    }

    #[Requirement('FR-NTF-008')]
    #[Requirement('FR-NTF-009')]
    #[Requirement('FR-NTF-010')]
    #[Requirement('NFR-I18N-016')]
    #[Requirement('NFR-PRIV-010')]
    public function test_the_digest_is_sent_once_a_day_from_its_time_with_the_unread_notices_in_the_recipients_language(): void
    {
        Mail::fake();
        // The drain runs the due tasks too: the changes happen before the day's digest time.
        $this->at('2026-12-08 04:00:00 UTC');
        $preferences = $this->app->make(NoticePreferences::class);
        self::assertNull($preferences->save($this->contributor, new NoticeSettings(true, true, 'beat@example.org')));
        self::assertNull($preferences->save($this->organizer, new NoticeSettings(true, true, 'anna@example.org')));
        $this->app->make(Accounts::class)->changeLanguage($this->contributor, 'de');
        $id = $this->booking();
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Probe', 'internalRemarks' => 'Schlüssel']), $this->editor));
        $this->drain();
        $this->notices()->markRead($this->notices()->inbox($this->organizer)[0]->id, $this->organizer);
        $task = $this->app->make(DigestTask::class);

        // 06:59 in Zurich is before the default time of 07:00.
        $this->at('2026-12-08 05:59:00 UTC');
        $task->run();
        $this->drain();
        Mail::assertNothingSent();

        $this->at('2026-12-08 06:05:00 UTC');
        $task->run();
        $task->run();
        $this->drain();

        Mail::assertSent(DigestMail::class, 2);
        Mail::assertSent(DigestMail::class, function (DigestMail $mail): bool {
            if (! $mail->hasTo('beat@example.org')) {
                return false;
            }
            $text = $mail->render();
            self::assertSame(2, $mail->count);
            self::assertStringContainsString('Buchung geändert von Eva Editor', $text);
            self::assertStringContainsString('Titel: Probe', $text);
            self::assertStringNotContainsString('Schlüssel', $text);

            return true;
        });
        // The organizer had read the newer notice: only the older one is mailed.
        Mail::assertSent(DigestMail::class, static fn (DigestMail $mail): bool => $mail->hasTo('anna@example.org') && $mail->count === 1);
        self::assertSame(0, DB::table(NoticeTable::TABLE)->where('account_id', $this->contributor)->where('digest_state', 'pending')->count());
        self::assertNotNull(DB::table(NoticePreferenceTable::TABLE)->where('account_id', $this->contributor)->value('last_digest_at'));

        // A later change waits for the next day's digest.
        self::assertNull($this->bookings->update($id, $this->draft(['title' => 'Hauptprobe']), $this->editor));
        $this->drain();
        $this->at('2026-12-08 15:00:00 UTC');
        $task->run();
        $this->drain();
        Mail::assertSent(DigestMail::class, 2);
        $this->at('2026-12-09 06:00:00 UTC');
        $task->run();
        $this->drain();
        Mail::assertSent(DigestMail::class, 4);
    }

    #[Requirement('NFR-I18N-016')]
    #[Requirement('NFR-PRIV-011')]
    public function test_a_digest_falls_back_to_the_tenant_language_and_goes_nowhere_when_switched_off(): void
    {
        Mail::fake();
        $this->app->make(RegionalSettings::class)->save(['locale.enabled' => 'en,de']);
        $this->app->make(Accounts::class)->changeLanguage($this->contributor, 'fr');
        $preferences = $this->app->make(NoticePreferences::class);
        self::assertNull($preferences->save($this->contributor, new NoticeSettings(true, true, 'beat@example.org')));
        self::assertNull($preferences->save($this->organizer, new NoticeSettings(true, true, 'anna@example.org')));
        $this->at('2026-12-08 04:00:00 UTC');
        $this->booking();
        self::assertNull($preferences->save($this->organizer, new NoticeSettings(true, false, 'anna@example.org')));

        $this->at('2026-12-08 07:00:00 UTC');
        $this->app->make(DigestTask::class)->run();
        $this->drain();

        Mail::assertSent(DigestMail::class, 1);
        Mail::assertSent(DigestMail::class, static fn (DigestMail $mail): bool => $mail->hasTo('beat@example.org') && str_contains($mail->render(), 'Booking created by Eva Editor'));
    }

    #[Requirement('FR-NTF-010')]
    #[Requirement('FR-NTF-017')]
    public function test_the_tenant_sets_the_digest_time_and_an_age_after_which_notices_go(): void
    {
        $schedule = $this->app->make(NoticeSchedule::class);
        self::assertSame(['07:00', null], [$schedule->digestTime(), $schedule->maxAge()]);
        self::assertSame(NoticeProblem::InvalidTime, $schedule->save('25:00', null, $this->editor));
        self::assertSame(NoticeProblem::InvalidAge, $schedule->save('06:30', 0, $this->editor));
        self::assertNull($schedule->save('06:30', 10, $this->editor));
        self::assertSame(['06:30', 10], [$schedule->digestTime(), $schedule->maxAge()]);

        $this->booking();
        $retention = $this->app->make(NoticeRetention::class);
        $this->at('2026-12-16 09:00:00 UTC');
        $retention->run();
        self::assertCount(3, DB::table(NoticeTable::TABLE)->get());
        $this->at('2026-12-17 09:00:01 UTC');
        $retention->run();
        self::assertCount(0, DB::table(NoticeTable::TABLE)->get());
        self::assertSame(1, DB::table('bookings')->count());
        self::assertSame(1, DB::table('audit_records')->where('action', 'notices.expired')->count());

        self::assertNull($schedule->save('06:30', null, $this->editor));
        self::assertNull($schedule->maxAge());
    }
}
