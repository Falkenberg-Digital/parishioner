<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\SessionDeadlines;
use App\Modules\Accounts\Contracts\SessionSummary;
use App\Modules\Accounts\Domain\SessionLimits;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Accounts\Infrastructure\SessionTable;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The sessions of a tenant's accounts: their limits, the instants they keep, their rows (ADR-0033). */
#[CoversClass(SessionTable::class)]
#[CoversClass(SessionSummary::class)]
#[CoversClass(SessionDeadlines::class)]
#[UsesClass(SessionLimits::class)]
#[UsesClass(TenantSettings::class)]
final class SessionTableTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
    }

    private function table(): SessionTable
    {
        return $this->app->make(SessionTable::class);
    }

    private function store(): Store
    {
        return new Store('test', new ArraySessionHandler(120));
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }

    /** @param array<string, mixed> $row */
    private function row(string $id, ?int $account, int $lastActivity, array $row = []): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $account, 'ip_address' => '192.0.2.1', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => $lastActivity, ...$row]);
    }

    #[Requirement('NFR-SEC-003')]
    public function test_without_settings_the_limits_are_the_defaults(): void
    {
        self::assertEquals(SessionLimits::defaults(), $this->table()->limits());
    }

    #[Requirement('FR-USR-006')]
    #[Requirement('NFR-TEN-005')]
    public function test_each_tenant_sets_its_own_limits(): void
    {
        $settings = $this->app->make(TenantSettings::class);
        $settings->put(SessionTable::IDLE_SETTING, '30');
        $settings->put(SessionTable::LIFETIME_SETTING, '2880');

        self::assertEquals(new SessionLimits(30, 2_880), $this->table()->limits());
        self::assertEquals(SessionLimits::defaults(), $this->asTenantB(fn (): SessionLimits => $this->table()->limits()));
    }

    /** @return iterable<string, array{string, string, int, int}> */
    public static function unusableSettings(): iterable
    {
        yield 'idle below the bound' => ['5', '2880', 720, 43_200];
        yield 'lifetime above the bound' => ['30', '200000', 720, 43_200];
        yield 'idle not a number' => ['thirty', '2880', 720, 2_880];
        yield 'idle negative' => ['-30', '2880', 720, 2_880];
        yield 'lifetime with a unit' => ['30', '2880m', 30, 43_200];
    }

    #[DataProvider('unusableSettings')]
    #[Requirement('NFR-SEC-003')]
    public function test_settings_outside_the_bounds_give_way_to_the_defaults(string $idle, string $lifetime, int $idleMinutes, int $absoluteMinutes): void
    {
        $settings = $this->app->make(TenantSettings::class);
        $settings->put(SessionTable::IDLE_SETTING, $idle);
        $settings->put(SessionTable::LIFETIME_SETTING, $lifetime);

        self::assertEquals(new SessionLimits($idleMinutes, $absoluteMinutes), $this->table()->limits());
    }

    public function test_a_setting_that_is_valid_alone_is_kept_when_the_other_is_missing(): void
    {
        $this->app->make(TenantSettings::class)->put(SessionTable::IDLE_SETTING, '30');

        self::assertEquals(new SessionLimits(30, SessionLimits::defaults()->absoluteMinutes), $this->table()->limits());
    }

    #[Requirement('FR-USR-006')]
    #[Requirement('NFR-A11Y-014')]
    public function test_a_session_keeps_when_it_was_signed_in_to_and_last_used_and_knows_when_it_ends(): void
    {
        $session = $this->store();
        self::assertNull($this->table()->deadlines($session->all()));

        $this->table()->signedIn($session);
        $start = $this->now();
        self::assertEquals(new SessionDeadlines($start + 720 * 60, $start + 43_200 * 60), $this->table()->deadlines($session->all()));

        $this->clock->advance(new DateInterval('PT11H'));
        self::assertTrue($this->table()->touch($session));
        self::assertEquals(new SessionDeadlines($this->now() + 720 * 60, $start + 43_200 * 60), $this->table()->deadlines($session->all()));
        self::assertSame([$start, $this->now()], [$session->get(SessionTable::SIGNED_IN_AT), $session->get(SessionTable::LAST_REQUEST_AT)]);
    }

    #[Requirement('FR-USR-006')]
    #[Requirement('NFR-SEC-003')]
    public function test_a_session_idle_longer_than_the_idle_period_is_refused(): void
    {
        $session = $this->store();
        $this->table()->signedIn($session);

        $this->clock->advance(new DateInterval('PT12H'));
        self::assertTrue($this->table()->touch($session));
        $this->clock->advance(new DateInterval('PT12H1S'));

        self::assertFalse($this->table()->touch($session));
    }

    #[Requirement('FR-USR-006')]
    #[Requirement('NFR-SEC-003')]
    public function test_a_session_older_than_the_lifetime_is_refused_even_when_it_was_used_throughout(): void
    {
        $session = $this->store();
        $this->table()->signedIn($session);
        for ($hour = 0; $hour < 30 * 2; $hour++) {
            $this->clock->advance(new DateInterval('PT12H'));
            self::assertTrue($this->table()->touch($session), "hour {$hour}");
        }

        $this->clock->advance(new DateInterval('PT1S'));

        self::assertFalse($this->table()->touch($session));
    }

    public function test_a_session_signed_in_before_the_instants_were_kept_starts_counting_now(): void
    {
        $session = $this->store();

        self::assertTrue($this->table()->touch($session));
        self::assertSame([$this->now(), $this->now()], [$session->get(SessionTable::SIGNED_IN_AT), $session->get(SessionTable::LAST_REQUEST_AT)]);
    }

    #[Requirement('NFR-SEC-004')]
    public function test_an_account_sees_its_own_sessions_the_latest_first_without_their_identifiers(): void
    {
        $anna = AccountFactory::new()->create();
        $bruno = AccountFactory::new()->create();
        $this->row('anna-laptop', $anna->id, 100, ['started_at' => 50]);
        $this->row('anna-phone', $anna->id, 300, ['ip_address' => null, 'user_agent' => '']);
        $this->row('bruno-laptop', $bruno->id, 200);
        $this->row('guest', null, 400);

        $sessions = $this->table()->of($anna->id, 'anna-laptop');

        self::assertCount(2, $sessions);
        [$phone, $laptop] = $sessions;
        self::assertSame([null, null, 300, false], [$phone->address, $phone->browser, $phone->lastRequestAt, $phone->current]);
        self::assertIsInt($phone->startedAt, 'the database records when a row was inserted');
        self::assertSame(['192.0.2.1', 'Firefox', 50, 100, true], [$laptop->address, $laptop->browser, $laptop->startedAt, $laptop->lastRequestAt, $laptop->current]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $laptop->handle);
        self::assertStringNotContainsString('anna', $laptop->handle.$phone->handle);
        self::assertNotSame($laptop->handle, $phone->handle);
    }

    #[Requirement('NFR-SEC-004')]
    #[Requirement('FR-USR-007')]
    public function test_an_account_ends_one_of_its_other_sessions_by_its_handle(): void
    {
        $anna = AccountFactory::new()->create();
        $bruno = AccountFactory::new()->create();
        $this->row('anna-laptop', $anna->id, 100);
        $this->row('anna-phone', $anna->id, 300);
        $this->row('bruno-laptop', $bruno->id, 200);
        $handles = [];
        foreach ([[$anna->id, 'anna-laptop'], [$bruno->id, 'bruno-laptop']] as [$account, $current]) {
            foreach ($this->table()->of($account, $current) as $session) {
                $handles[$current === 'anna-laptop' ? ($session->current ? 'anna-laptop' : 'anna-phone') : 'bruno-laptop'] = $session->handle;
            }
        }

        self::assertFalse($this->table()->end($anna->id, $handles['anna-laptop'], 'anna-laptop'), 'the current session ends by signing out');
        self::assertFalse($this->table()->end($anna->id, $handles['bruno-laptop'], 'anna-laptop'), 'another account\'s session');
        self::assertFalse($this->table()->end($anna->id, str_repeat('0', 32), 'anna-laptop'));
        self::assertTrue($this->table()->end($anna->id, $handles['anna-phone'], 'anna-laptop'));

        self::assertSame(['anna-laptop', 'bruno-laptop'], DB::table('sessions')->orderBy('id')->pluck('id')->all());
    }

    #[Requirement('NFR-SEC-004')]
    #[Requirement('FR-USR-007')]
    public function test_an_account_ends_all_its_other_sessions_and_its_remember_token_changes(): void
    {
        $anna = AccountFactory::new()->create(['remember_token' => 'old-token']);
        $bruno = AccountFactory::new()->create(['remember_token' => 'bruno-token']);
        $this->row('anna-laptop', $anna->id, 100);
        $this->row('anna-phone', $anna->id, 300);
        $this->row('anna-tablet', $anna->id, 300);
        $this->row('bruno-laptop', $bruno->id, 200);

        self::assertSame(2, $this->table()->endOthers($anna->id, 'anna-laptop'));

        self::assertSame(['anna-laptop', 'bruno-laptop'], DB::table('sessions')->orderBy('id')->pluck('id')->all());
        self::assertNotSame('old-token', Account::query()->findOrFail($anna->id)->getRememberToken());
        self::assertSame('bruno-token', Account::query()->findOrFail($bruno->id)->getRememberToken());
    }
}
