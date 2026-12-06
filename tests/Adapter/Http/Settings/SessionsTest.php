<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Settings;

use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Adapters\Http\Settings\SecurityController;
use App\Adapters\Http\Settings\SessionsController;
use App\Modules\Accounts\Infrastructure\EnforceSessionLimits;
use App\Modules\Accounts\Infrastructure\IgnoreRememberMe;
use App\Modules\Accounts\Infrastructure\SessionTable;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Sessions end by the tenant's limits, warn before they do, and can be listed and ended (ADR-0033). */
#[CoversClass(EnforceSessionLimits::class)]
#[CoversClass(IgnoreRememberMe::class)]
#[CoversClass(SessionsController::class)]
#[CoversClass(SecurityController::class)]
#[CoversClass(HandleInertiaRequests::class)]
final class SessionsTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
    }

    private function signIn(): void
    {
        $account = AccountFactory::new()->create(['username' => 'anna']);
        $this->post(route('login.store'), ['username' => 'anna', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($account);
    }

    #[Requirement('FR-USR-006')]
    #[Requirement('NFR-SEC-003')]
    public function test_a_session_idle_past_the_tenants_idle_period_asks_for_a_sign_in_again(): void
    {
        $this->app->make(TenantSettings::class)->put(SessionTable::IDLE_SETTING, '30');
        $this->signIn();

        $this->clock->advance(new DateInterval('PT30M'));
        $this->get(route('dashboard'))->assertOk();
        $this->clock->advance(new DateInterval('PT30M1S'));

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    #[Requirement('FR-USR-006')]
    #[Requirement('NFR-SEC-003')]
    public function test_a_session_past_its_lifetime_ends_although_it_was_active(): void
    {
        $this->app->make(TenantSettings::class)->put(SessionTable::LIFETIME_SETTING, '1440');
        $this->signIn();
        foreach (range(1, 4) as $quarter) {
            $this->clock->advance(new DateInterval('PT6H'));
            $this->get(route('dashboard'))->assertOk();
        }

        $this->clock->advance(new DateInterval('PT1S'));

        $this->getJson(route('dashboard'))->assertUnauthorized();
        $this->assertGuest();
    }

    #[Requirement('NFR-A11Y-014')]
    public function test_every_signed_in_page_knows_when_its_session_ends(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('session', null));
        $this->signIn();
        $start = $this->clock->now()->getTimestamp();
        $this->clock->advance(new DateInterval('PT1H'));

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('session.now', $start + 3_600)
            ->where('session.idleEndsAt', $start + 3_600 + 720 * 60)
            ->where('session.lifetimeEndsAt', $start + 43_200 * 60));
    }

    public function test_a_remember_me_field_is_ignored(): void
    {
        AccountFactory::new()->create(['username' => 'anna']);

        $response = $this->post(route('login.store'), ['username' => 'anna', 'password' => 'password', 'remember' => 'on']);

        $response->assertRedirect();
        self::assertSame([], array_filter($response->headers->getCookies(), static fn ($cookie): bool => str_starts_with($cookie->getName(), 'remember_')));
        self::assertEmpty(Auth::user()?->getRememberToken());
    }

    /** @param array<string, mixed> $row */
    private function row(string $id, int $account, int $lastActivity): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $account, 'ip_address' => '192.0.2.1', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => $lastActivity]);
    }

    #[Requirement('NFR-SEC-004')]
    #[Requirement('FR-USR-007')]
    public function test_a_user_lists_their_sessions_and_ends_one_of_them(): void
    {
        $account = AccountFactory::new()->create();
        $this->actingAs($account);
        $this->row('other-device', $account->id, 100);
        $this->row('third-device', $account->id, 50);

        $handle = '';
        $this->get(route('sessions.edit'))->assertOk()->assertInertia(function (Assert $page) use (&$handle): void {
            $page->component('settings/Sessions')->has('sessions', 2)->where('sessions.0.address', '192.0.2.1')->where('sessions.0.current', false);
            $handle = $page->toArray()['props']['sessions'][0]['handle'];
        });
        self::assertIsString($handle);

        $this->delete(route('sessions.destroy', ['handle' => $handle]))->assertRedirect(route('sessions.edit'))->assertInertiaFlash('toast.message', __('settings.sessions.ended'));
        self::assertSame(['third-device'], DB::table('sessions')->pluck('id')->all());
        $this->get(route('sessions.edit'))->assertInertia(fn (Assert $page) => $page->has('sessions', 1));

        $this->delete(route('sessions.destroy', ['handle' => $handle]))->assertRedirect(route('sessions.edit'))->assertInertiaFlashMissing('toast');
        $this->delete('/settings/sessions/not-a-handle')->assertNotFound();
    }

    #[Requirement('NFR-SEC-004')]
    #[Requirement('FR-USR-007')]
    public function test_a_user_ends_all_their_other_sessions(): void
    {
        $account = AccountFactory::new()->create();
        $this->row('other-device', $account->id, 100);
        $this->row('third-device', $account->id, 50);

        $this->actingAs($account)->delete(route('sessions.destroy-others'))
            ->assertRedirect(route('sessions.edit'))
            ->assertInertiaFlash('toast.message', __('settings.sessions.others_ended'));

        self::assertSame([], DB::table('sessions')->pluck('id')->all());
        $this->assertAuthenticatedAs($account);
    }

    #[Requirement('NFR-SEC-004')]
    public function test_the_session_list_needs_a_signed_in_user(): void
    {
        $this->get(route('sessions.edit'))->assertRedirect(route('login'));
        $this->delete(route('sessions.destroy-others'))->assertRedirect(route('login'));
    }

    #[Requirement('NFR-SEC-004')]
    public function test_a_password_change_ends_every_other_session(): void
    {
        $account = AccountFactory::new()->create();
        $this->row('other-device', $account->id, 100);

        $this->actingAs($account)->from(route('security.edit'))->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'Glockenturm-Abendmesse-42',
            'password_confirmation' => 'Glockenturm-Abendmesse-42',
        ])->assertSessionHasNoErrors();

        self::assertSame([], DB::table('sessions')->pluck('id')->all());
        $this->assertAuthenticatedAs($account);
    }
}
