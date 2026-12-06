<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Domain\PasswordPolicy;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Accounts\Infrastructure\SignIn;
use App\Modules\Accounts\Infrastructure\SignInAttempts;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Hashing\Argon2IdHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The sign-in check of ADR-0032 items 4, 6 and 8, behind Fortify's sign-in route. */
#[CoversClass(SignIn::class)]
#[CoversClass(SignInAttempts::class)]
#[CoversClass(AccountsServiceProvider::class)]
final class SignInTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
        $this->app->forgetInstance(SignInAttempts::class);
        $this->app->forgetInstance(SignIn::class);
    }

    /** @param array<string, string> $server */
    private function signIn(string $username, string $password, array $server = []): void
    {
        $this->withServerVariables($server)->post(route('login.store'), ['username' => $username, 'password' => $password]);
    }

    private function failTimes(int $times, string $username, string $address = '10.0.0.1'): void
    {
        foreach (range(1, $times) as $ignored) {
            $this->signIn($username, 'wrong-password', ['REMOTE_ADDR' => $address]);
        }
    }

    #[Requirement('NFR-SEC-034')]
    public function test_the_delay_grows_with_each_failure_and_ends_once_it_has_passed(): void
    {
        $account = AccountFactory::new()->create(['username' => 'anna']);
        $this->failTimes(6, 'anna');

        $this->signIn('anna', 'password', ['REMOTE_ADDR' => '10.0.0.1']);
        $this->assertGuest();
        self::assertSame(2, $this->app->make(SignInAttempts::class)->wait('anna', '10.0.0.1'));

        $this->clock->advance(new DateInterval('PT2S'));
        $this->failTimes(1, 'anna');
        self::assertSame(4, $this->app->make(SignInAttempts::class)->wait('anna', '10.0.0.1'));

        $this->clock->advance(new DateInterval('PT4S'));
        $this->signIn('anna', 'password', ['REMOTE_ADDR' => '10.0.0.1']);
        $this->assertAuthenticatedAs($account);
        self::assertSame(0, $this->app->make(SignInAttempts::class)->wait('anna', '10.0.0.2'), 'A successful sign-in clears the count of the account.');
    }

    #[Requirement('NFR-SEC-034')]
    public function test_failures_against_one_account_do_not_delay_another_account_from_another_address(): void
    {
        AccountFactory::new()->create(['username' => 'anna']);
        $bruno = AccountFactory::new()->create(['username' => 'bruno']);
        $this->failTimes(8, 'anna', '10.0.0.1');

        self::assertGreaterThan(0, $this->app->make(SignInAttempts::class)->wait('anna', '10.0.0.9'), 'The account is delayed from every address.');
        self::assertGreaterThan(0, $this->app->make(SignInAttempts::class)->wait('bruno', '10.0.0.1'), 'The address is delayed for every account.');

        $this->signIn('bruno', 'password', ['REMOTE_ADDR' => '10.0.0.2']);
        $this->assertAuthenticatedAs($bruno);
    }

    #[Requirement('NFR-SEC-034')]
    public function test_failures_older_than_the_window_are_forgotten_and_nothing_locks_for_good(): void
    {
        $attempts = $this->app->make(SignInAttempts::class);
        foreach (range(1, 30) as $ignored) {
            $attempts->failed('anna', '10.0.0.1');
        }
        self::assertSame(900, $attempts->wait('anna', '10.0.0.1'));

        $this->clock->advance(new DateInterval('PT30M1S'));

        self::assertSame(0, $attempts->wait('anna', '10.0.0.1'));
        $attempts->failed('anna', '10.0.0.1');
        self::assertSame(0, $attempts->wait('anna', '10.0.0.1'), 'The count starts again from one.');
    }

    #[Requirement('NFR-SEC-034')]
    public function test_clearing_the_account_lets_it_sign_in_from_another_address_at_once(): void
    {
        $attempts = $this->app->make(SignInAttempts::class);
        foreach (range(1, 7) as $ignored) {
            $attempts->failed('Anna', '10.0.0.1');
        }

        $attempts->clear('anna');

        self::assertSame(0, $attempts->wait('ANNA', '10.0.0.2'));
        self::assertGreaterThan(0, $attempts->wait('anna', '10.0.0.1'), 'The address keeps its own count.');
    }

    #[Requirement('NFR-SEC-006')]
    public function test_a_password_stored_with_other_parameters_is_hashed_again_at_sign_in(): void
    {
        $weaker = (new Argon2IdHasher(['memory' => 512, 'time' => 1, 'threads' => 1]))->make('password');
        $account = AccountFactory::new()->create(['password' => $weaker]);

        $this->signIn($account->username, 'password');

        $this->assertAuthenticatedAs($account);
        $stored = (string) DB::table('accounts')->where('id', $account->id)->value('password');
        self::assertNotSame($weaker, $stored);
        self::assertFalse(Hash::needsRehash($stored));
    }

    #[Requirement('NFR-SEC-007')]
    public function test_the_bundled_list_is_read_without_its_comment_lines(): void
    {
        $list = AccountsServiceProvider::compromised(base_path(AccountsServiceProvider::COMPROMISED));

        self::assertContains('1qaz2wsx3edc', $list);
        self::assertSame([], array_filter($list, static fn (string $line): bool => str_starts_with($line, '#')));
        self::assertSame([], AccountsServiceProvider::compromised(base_path('no-such-file.txt')));
        self::assertNotSame([], $this->app->make(PasswordPolicy::class)->problems('1QAZ2WSX3EDC', []));
    }
}
