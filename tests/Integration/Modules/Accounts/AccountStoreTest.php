<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\PasswordProblem;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\UsernameProblem;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\AccountStore;
use App\Modules\Accounts\Infrastructure\SignInAttempts;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditRecord;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Settings\TenantSettings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Factories\PersonFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

#[CoversClass(AccountStore::class)]
#[CoversClass(Account::class)]
final class AccountStoreTest extends TestCase
{
    use TenantDatabases;

    private Accounts $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = $this->app->make(Accounts::class);
    }

    #[Requirement('FR-USR-001')]
    public function test_an_account_is_opened_for_a_person_with_a_hashed_password(): void
    {
        $person = PersonFactory::new()->create();

        $id = $this->accounts->open($person->id, ' Anna.Muster ', 'Kirchturm-Glocke-7', AccountStatus::Active);

        self::assertEquals(new AccountSummary($id, $person->id, 'anna.muster', AccountStatus::Active, false), $this->accounts->find($id));
        self::assertEquals($this->accounts->find($id), $this->accounts->findByUsername('ANNA.MUSTER'));
        $hash = (string) DB::table('accounts')->where('id', $id)->value('password');
        self::assertStringStartsWith('$argon2id$', $hash);
        self::assertTrue(Hash::check('Kirchturm-Glocke-7', $hash));
    }

    #[Requirement('NFR-SEC-006')]
    public function test_the_password_is_stored_with_argon2id(): void
    {
        self::assertSame('argon2id', config('hashing.driver'));
    }

    #[Requirement('FR-USR-001')]
    public function test_a_person_holds_at_most_one_account(): void
    {
        $person = PersonFactory::new()->create();
        $this->accounts->open($person->id, 'anna', 'Kirchturm-Glocke-7', AccountStatus::Active);

        $this->expectExceptionObject(new InvalidArgumentException("Person {$person->id} already holds an account."));

        $this->accounts->open($person->id, 'anna-2', 'Kirchturm-Glocke-7', AccountStatus::Active);
    }

    #[Requirement('FR-USR-001')]
    public function test_an_account_cannot_exist_without_its_person(): void
    {
        $this->expectException(QueryException::class);

        AccountFactory::new()->create(['person_id' => 999_999]);
    }

    #[Requirement('FR-USR-004')]
    public function test_an_invalid_or_taken_username_is_refused_when_opening(): void
    {
        AccountFactory::new()->create(['username' => 'anna']);

        foreach (['Anna', 'a b'] as $username) {
            try {
                $this->accounts->open(PersonFactory::new()->create()->id, $username, 'Kirchturm-Glocke-7', AccountStatus::Active);
                self::fail("{$username} was accepted.");
            } catch (InvalidArgumentException $refused) {
                self::assertSame('The username is refused.', $refused->getMessage());
            }
        }
    }

    #[Requirement('NFR-SEC-007')]
    public function test_a_password_equal_to_the_persons_name_or_address_or_the_tenants_name_is_refused(): void
    {
        $person = PersonFactory::new()->create(['first_name' => 'Anna', 'last_name' => 'Musterfrau', 'email' => 'anna.musterfrau@example.ch']);
        $account = AccountFactory::new()->create(['person_id' => $person->id, 'username' => 'anna']);
        $this->app->make(TenantSettings::class)->put('tenant.name', 'Pfarrei Baden-Wettingen');

        foreach (['Anna Musterfrau', 'anna.musterfrau@example.ch', 'pfarrei baden-wettingen'] as $password) {
            self::assertSame([PasswordProblem::MatchesIdentity], $this->accounts->changePassword($account->id, $password), $password);
        }
        $this->expectExceptionObject(new InvalidArgumentException('The password breaks the password policy.'));
        $this->accounts->open(PersonFactory::new()->create()->id, 'bruno', 'short', AccountStatus::Active);
    }

    #[Requirement('NFR-SEC-007')]
    public function test_a_password_of_the_bundled_list_is_refused(): void
    {
        $account = AccountFactory::new()->create();

        self::assertSame([PasswordProblem::Compromised], $this->accounts->changePassword($account->id, '1qaz2wsx3edc'));
    }

    #[Requirement('FR-USR-009')]
    public function test_a_new_password_is_stored_and_no_longer_has_to_be_changed(): void
    {
        $account = AccountFactory::new()->create(['must_change_password' => true]);

        self::assertSame([], $this->accounts->changePassword($account->id, 'Kirchturm-Glocke-7'));

        $account->refresh();
        self::assertTrue(Hash::check('Kirchturm-Glocke-7', $account->password));
        self::assertFalse($account->must_change_password);
    }

    #[Requirement('FR-USR-034')]
    public function test_a_username_changes_only_when_it_is_valid_and_free(): void
    {
        AccountFactory::new()->create(['username' => 'bruno']);
        $account = AccountFactory::new()->create(['username' => 'anna']);

        self::assertSame(UsernameProblem::Invalid, $this->accounts->changeUsername($account->id, 'a b'));
        self::assertSame(UsernameProblem::Taken, $this->accounts->changeUsername($account->id, 'BRUNO'));
        self::assertNull($this->accounts->changeUsername($account->id, 'anna'));
        self::assertNull($this->accounts->changeUsername($account->id, 'Anna-M'));
        self::assertSame('anna-m', $account->refresh()->username);
        self::assertNull($this->accounts->findByUsername('a b'));
        self::assertNull($this->accounts->find(999_999));
    }

    #[Requirement('NFR-SEC-008')]
    public function test_the_summary_tells_whether_a_second_factor_is_enrolled(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();

        self::assertTrue($this->accounts->find($account->id)?->twoFactorEnabled);
    }

    private function sessionRow(string $id, int $account): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $account, 'ip_address' => null, 'user_agent' => '', 'payload' => '', 'last_activity' => 1]);
    }

    #[Requirement('FR-USR-031')]
    public function test_the_tenants_accounts_are_listed_by_username(): void
    {
        AccountFactory::new()->create(['username' => 'zora']);
        AccountFactory::new()->create(['username' => 'anna']);

        self::assertSame(['anna', 'zora'], array_map(static fn (AccountSummary $account): string => $account->username, $this->accounts->all()));
    }

    #[Requirement('FR-USR-033')]
    #[Requirement('NFR-SEC-043')]
    public function test_deactivation_ends_every_session_and_reactivation_restores_the_account(): void
    {
        $anna = AccountFactory::new()->create()->id;
        $bruno = AccountFactory::new()->create()->id;
        $this->sessionRow('anna-laptop', $anna);
        $this->sessionRow('anna-phone', $anna);
        $this->sessionRow('bruno-laptop', $bruno);

        $this->accounts->deactivate($anna);

        self::assertSame(AccountStatus::Deactivated, $this->accounts->find($anna)?->status);
        self::assertSame(['bruno-laptop'], DB::table('sessions')->pluck('id')->all());

        $this->accounts->reactivate($anna);
        self::assertSame(AccountStatus::Active, $this->accounts->find($anna)?->status);
    }

    public function test_reactivation_leaves_an_account_that_was_not_deactivated_as_it_is(): void
    {
        $invited = AccountFactory::new()->withStatus(AccountStatus::Invited)->create()->id;

        $this->accounts->reactivate($invited);

        self::assertSame(AccountStatus::Invited, $this->accounts->find($invited)?->status);
    }

    #[Requirement('NFR-SEC-044')]
    public function test_a_one_time_password_replaces_the_password_ends_every_session_and_must_be_changed(): void
    {
        $account = AccountFactory::new()->create(['username' => 'anna'])->id;
        $this->sessionRow('anna-laptop', $account);
        $attempts = $this->app->make(SignInAttempts::class);
        foreach (range(1, 10) as $attempt) {
            $attempts->failed('anna', '192.0.2.1');
        }
        self::assertGreaterThan(0, $attempts->wait('anna', '192.0.2.2'));

        $password = $this->accounts->issueOneTimePassword($account);

        self::assertMatchesRegularExpression('/^[a-hj-km-np-z2-9]{5}(-[a-hj-km-np-z2-9]{5}){3}$/', $password);
        self::assertNotSame($password, $this->accounts->issueOneTimePassword($account));
        $password = $this->accounts->issueOneTimePassword($account);
        self::assertTrue(Hash::check($password, (string) DB::table('accounts')->where('id', $account)->value('password')));
        self::assertTrue($this->accounts->find($account)?->mustChangePassword);
        self::assertSame(0, DB::table('sessions')->count());
        self::assertSame(0, $attempts->wait('anna', '192.0.2.2'), 'the account is no longer throttled');

        self::assertSame([], $this->accounts->changePassword($account, 'Kirchturm-Glocke-7'));
        self::assertFalse($this->accounts->find($account)?->mustChangePassword);
    }

    #[Requirement('NFR-SEC-037')]
    public function test_each_change_of_an_account_is_audited_with_its_values_and_no_change_is_audited_twice(): void
    {
        $person = PersonFactory::new()->create();
        $id = $this->accounts->open($person->id, 'anna', 'Kirchturm-Glocke-7', AccountStatus::Active);
        $this->accounts->changeUsername($id, 'anna.m');
        $this->accounts->changeUsername($id, 'anna.m');
        $this->accounts->changePassword($id, 'Glockenturm-Abendmesse-42');
        $this->sessionRow('anna-laptop', $id);
        $this->accounts->deactivate($id);
        $this->accounts->deactivate($id);
        $this->accounts->reactivate($id);
        $this->accounts->reactivate($id);
        $this->accounts->issueOneTimePassword($id);
        $this->accounts->deactivate(999_999);

        $records = $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 100)->records;
        self::assertSame([
            ['accounts.one-time-password-issued', null, null],
            ['accounts.reactivated', ['status' => 'deactivated'], ['status' => 'active']],
            ['accounts.sessions-ended', null, ['sessions' => 1]],
            ['accounts.deactivated', ['status' => 'active'], ['status' => 'deactivated']],
            ['accounts.password-changed', null, null],
            ['accounts.username-changed', ['username' => 'anna'], ['username' => 'anna.m']],
            ['accounts.opened', null, ['username' => 'anna', 'status' => 'active']],
        ], array_map(static fn (AuditRecord $record): array => [$record->action, $record->before, $record->after], $records));
        foreach ($records as $record) {
            self::assertSame(['account', (string) $id], [$record->subjectType, $record->subjectId]);
        }
    }

    #[Requirement('FR-ADM-005')]
    #[Requirement('FR-USR-032')]
    public function test_a_deactivated_account_is_deleted_with_its_grants_and_sessions_and_its_person_stays(): void
    {
        $person = PersonFactory::new()->create();
        $id = $this->accounts->open($person->id, 'anna', 'Kirchturm-Glocke-7', AccountStatus::Active);
        $this->app->make(Permissions::class)->replace($id, [new Grant(Permission::ManageNews)]);
        $this->accounts->deactivate($id);
        $this->sessionRow('anna-laptop', $id);

        $this->accounts->delete($id);

        self::assertNull($this->accounts->find($id));
        self::assertSame(0, DB::table('account_permissions')->count());
        self::assertSame(0, DB::table('sessions')->count());
        self::assertSame(1, DB::table('people')->where('id', $person->id)->count());
        $record = $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.deleted'), 1, 10)->records[0];
        self::assertSame([(string) $id, ['username' => 'anna', 'status' => 'deactivated']], [$record->subjectId, $record->before]);
        self::assertGreaterThan($id, $this->accounts->open($person->id, 'anna', 'Kirchturm-Glocke-7', AccountStatus::Active), 'the person may hold an account again');
    }

    /** @return iterable<string, array{AccountStatus|null}> */
    public static function undeletable(): iterable
    {
        yield 'active' => [AccountStatus::Active];
        yield 'invited' => [AccountStatus::Invited];
        yield 'missing' => [null];
    }

    #[DataProvider('undeletable')]
    #[Requirement('FR-ADM-005')]
    public function test_only_a_deactivated_account_is_deleted(?AccountStatus $status): void
    {
        $id = $status === null ? 999_999 : AccountFactory::new()->withStatus($status)->create()->id;

        try {
            $this->accounts->delete($id);
            self::fail('Only a deactivated account is deleted.');
        } catch (InvalidArgumentException) {
        }

        self::assertSame($status === null ? 0 : 1, DB::table('accounts')->count());
    }

    #[Requirement('NFR-I18N-003')]
    public function test_an_account_keeps_its_own_language(): void
    {
        $account = AccountFactory::new()->create();
        $store = $this->app->make(AccountStore::class);
        self::assertNull($store->languageOf($account->id));

        $this->accounts->changeLanguage($account->id, 'it');
        $this->accounts->changeLanguage($account->id, 'it');

        self::assertSame('it', $store->languageOf($account->id));
        self::assertSame('it', $this->accounts->find($account->id)?->language);
        self::assertCount(1, $this->app->make(AuditTrail::class)->search(new AuditFilter(action: 'accounts.language-changed'), 1, 10)->records);

        $this->accounts->changeLanguage($account->id, null);
        self::assertNull($store->languageOf($account->id));
        self::assertNull($store->languageOf($account->id + 1));
    }

    public function test_a_language_that_is_not_shipped_is_refused(): void
    {
        $account = AccountFactory::new()->create();

        try {
            $this->accounts->changeLanguage($account->id, 'es');
            self::fail('A language that is not shipped was stored.');
        } catch (InvalidArgumentException) {
            self::assertNull($account->refresh()->locale);
        }
    }
}
