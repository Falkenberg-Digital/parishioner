<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\InvitationNotValid;
use App\Modules\Accounts\Contracts\Invitations;
use App\Modules\Accounts\Contracts\InvitationState;
use App\Modules\Accounts\Contracts\InvitationSummary;
use App\Modules\Accounts\Contracts\PasswordProblem;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\UsernameProblem;
use App\Modules\Accounts\Infrastructure\InvitationMail;
use App\Modules\Accounts\Infrastructure\InvitationStore;
use App\Modules\Accounts\Infrastructure\SendInvitation;
use App\Modules\People\Infrastructure\PeopleDirectory;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Invitations of ADR-0037: mailed once with a token stored only as a hash, accepted once while open. */
#[CoversClass(InvitationStore::class)]
#[CoversClass(SendInvitation::class)]
#[CoversClass(InvitationMail::class)]
#[CoversClass(PeopleDirectory::class)]
final class InvitationStoreTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private Invitations $invitations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
        $this->freezeSecond();
        Mail::fake();
        $this->invitations = $this->app->make(Invitations::class);
    }

    private function person(string $email = 'anna@example.ch'): int
    {
        return PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Muster', 'email' => $email])->id;
    }

    /** Runs the drain, which mails the invitations, and returns the token of each mail. @return list<string> */
    private function mailed(): array
    {
        $this->app->make(Drain::class)->run();
        $tokens = [];
        Mail::assertSent(InvitationMail::class, static function (InvitationMail $mail) use (&$tokens): bool {
            $tokens[] = substr($mail->link, strrpos($mail->link, '/') + 1);

            return true;
        });

        return $tokens;
    }

    private function forward(int $days): void
    {
        $this->clock->advance(new DateInterval("P{$days}D"));
    }

    #[Requirement('FR-USR-029')]
    public function test_an_invitation_is_mailed_once_to_the_person_with_a_link_whose_token_is_stored_only_as_a_hash(): void
    {
        $person = $this->person();

        $id = $this->invitations->invite($person, 'de', null);
        self::assertSame(0, DB::table('account_invitations')->whereNotNull('token_hash')->count(), 'no token before the mail');
        $tokens = $this->mailed();
        $this->app->make(Drain::class)->run();

        Mail::assertSentCount(1);
        Mail::assertSent(InvitationMail::class, static fn (InvitationMail $mail): bool => $mail->hasTo('anna@example.ch')
            && $mail->link === 'http://tenant-a.localhost/invitation/'.$tokens[0]
            && $mail->name === 'Anna Muster' && $mail->host === 'tenant-a.localhost' && $mail->days === 7
            && $mail->locale === 'de_CH');
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $tokens[0]);
        $row = DB::table('account_invitations')->sole();
        self::assertSame([hash('sha256', $tokens[0]), '2026-12-07 08:00:00', '2026-12-14 08:00:00'], [$row->token_hash, $row->sent_at, $row->expires_at]);
        self::assertEquals(new InvitationSummary($id, $person, 'de', strtotime('2026-12-07T08:00:00Z'), strtotime('2026-12-14T08:00:00Z'), strtotime('2026-12-07T08:00:00Z'), InvitationState::Open), $this->invitations->forToken($tokens[0]));
        self::assertStringNotContainsString($tokens[0], (string) json_encode(DB::table(OutboxTable::TABLE)->get()), 'the outbox never holds the token');
        self::assertSame('accounts.invited', $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 10)->records[0]->action);
    }

    #[Requirement('FR-USR-029')]
    public function test_the_mail_is_written_in_the_invitations_language(): void
    {
        $mail = new InvitationMail('Anna Muster', 'tenant-a.localhost', 'http://tenant-a.localhost/invitation/abc', 7);

        $text = $mail->locale('de_CH')->render();

        self::assertStringContainsString('Guten Tag Anna Muster', $text);
        self::assertStringContainsString('während 7 Tagen', $text);
        self::assertStringContainsString('http://tenant-a.localhost/invitation/abc', $text);
        self::assertStringContainsString('once, for one day:', (new InvitationMail('Anna', 'h', 'l', 1))->locale('en')->render());
    }

    #[Requirement('FR-USR-029')]
    public function test_the_period_comes_from_the_tenant_setting_within_one_and_thirty_days(): void
    {
        $settings = $this->app->make(TenantSettings::class);
        $store = $this->app->make(InvitationStore::class);

        self::assertSame(7, $store->days());
        foreach (['3' => 3, '0' => 1, '90' => 30, 'soon' => 7] as $value => $days) {
            $settings->put(InvitationStore::DAYS_SETTING, (string) $value);
            self::assertSame($days, $store->days());
        }
    }

    #[Requirement('FR-USR-029')]
    #[Requirement('FR-USR-031')]
    public function test_a_person_who_holds_an_account_is_not_invited_and_the_language_must_be_shipped(): void
    {
        $holder = AccountFactory::new()->withStatus(AccountStatus::Deactivated)->create();

        try {
            $this->invitations->invite($holder->person_id, 'en', null);
            self::fail('A deactivated account gets no invitation.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        $this->invitations->invite($this->person(), 'es', null);
    }

    #[Requirement('FR-USR-030')]
    public function test_a_valid_invitation_opens_an_active_account_without_permissions_once(): void
    {
        $person = $this->person();
        $this->invitations->invite($person, 'en', null);
        [$token] = $this->mailed();

        self::assertSame([], $this->invitations->accept($token, 'Anna.Muster', 'Glockenturm-Abendmesse-42'));

        $account = $this->app->make(Accounts::class)->findByUsername('anna.muster');
        self::assertNotNull($account);
        self::assertSame([$person, AccountStatus::Active], [$account->personId, $account->status]);
        self::assertSame([], $this->app->make(Permissions::class)->held($account->id));
        self::assertNull($this->invitations->forToken($token));
        self::assertNull(DB::table('account_invitations')->value('token_hash'));
        self::assertSame(['accounts.invitation-accepted', 'accounts.opened'], array_slice(array_map(static fn ($record): string => $record->action, $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 10)->records), 0, 2));

        $this->expectException(InvitationNotValid::class);
        $this->invitations->accept($token, 'anna2', 'Glockenturm-Abendmesse-42');
    }

    #[Requirement('FR-USR-030')]
    public function test_a_refused_username_or_password_opens_no_account_and_leaves_the_invitation_open(): void
    {
        $this->invitations->invite($this->person(), 'en', null);
        [$token] = $this->mailed();
        AccountFactory::new()->create(['username' => 'taken']);

        self::assertSame([UsernameProblem::Taken, PasswordProblem::TooShort], $this->invitations->accept($token, 'taken', 'short'));
        self::assertSame([UsernameProblem::Invalid], $this->invitations->accept($token, '-', 'Glockenturm-Abendmesse-42'));
        self::assertSame([PasswordProblem::MatchesIdentity], $this->invitations->accept($token, 'anna', 'anna@example.ch'));
        self::assertNotNull($this->invitations->forToken($token));
    }

    /** @return iterable<string, array{callable(self, int): void}> */
    public static function closedInvitations(): iterable
    {
        yield 'expired' => [static fn (self $test, int $id) => $test->forward(7)];
        yield 'withdrawn' => [static fn (self $test, int $id) => $test->invitations->withdraw($id)];
        yield 'sent again' => [static fn (self $test, int $id) => $test->invitations->sendAgain($id, null)];
    }

    /** @param callable(self, int): void $close */
    #[DataProvider('closedInvitations')]
    #[Requirement('FR-USR-029')]
    #[Requirement('FR-USR-030')]
    public function test_an_expired_withdrawn_or_replaced_invitation_creates_no_account(callable $close): void
    {
        $id = $this->invitations->invite($this->person(), 'en', null);
        [$token] = $this->mailed();

        $close($this, $id);

        self::assertNull($this->invitations->forToken($token));
        try {
            $this->invitations->accept($token, 'anna', 'Glockenturm-Abendmesse-42');
            self::fail('A closed invitation opens no account.');
        } catch (InvitationNotValid) {
        }
        self::assertSame(0, DB::table('accounts')->count());
    }

    #[Requirement('FR-USR-030')]
    public function test_an_unknown_token_creates_no_account(): void
    {
        $this->expectException(InvitationNotValid::class);

        $this->invitations->accept('no-such-token', 'anna', 'Glockenturm-Abendmesse-42');
    }

    #[Requirement('FR-USR-029')]
    public function test_the_pending_list_holds_the_newest_invitation_of_each_person_without_an_account(): void
    {
        $anna = $this->person();
        $first = $this->invitations->invite($anna, 'en', null);
        $this->forward(1);
        $again = $this->invitations->sendAgain($first, 7);
        $ben = $this->person('ben@example.ch');
        $withdrawn = $this->invitations->invite($ben, 'fr', null);
        $this->invitations->withdraw($withdrawn);
        $this->invitations->withdraw($withdrawn);
        $carla = $this->person('carla@example.ch');
        $this->invitations->invite($carla, 'it', null);
        [, $token] = $this->mailed();
        $this->invitations->accept($token, 'carla', 'Glockenturm-Abendmesse-42');

        $pending = $this->invitations->pending();
        self::assertSame([[$withdrawn, InvitationState::Withdrawn], [$again, InvitationState::Open]], array_map(static fn (InvitationSummary $invitation): array => [$invitation->id, $invitation->state], $pending));
        self::assertNull($pending[0]->sentAt, 'a withdrawn invitation is not mailed');
        self::assertSame(7, (int) DB::table('account_invitations')->where('id', $again)->value('invited_by'));
        self::assertSame(1, $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.invitation-withdrawn'), 1, 10)->total, 'withdrawn once');

        $this->forward(7);
        self::assertSame(InvitationState::Expired, $this->invitations->pending()[1]->state);
    }

    public function test_sending_again_an_unknown_invitation_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->invitations->sendAgain(999, null);
    }

    public function test_a_person_without_an_address_gets_no_mail(): void
    {
        $person = PersonFactory::new()->create(['email' => null])->id;
        $this->invitations->invite($person, 'en', null);

        $this->app->make(Drain::class)->run();

        Mail::assertNothingSent();
    }
}
