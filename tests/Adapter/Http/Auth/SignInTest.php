<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Auth;

use App\Adapters\Http\Middleware\HandleInertiaRequests;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Sign-in by username and password through the HTTP adapter (FR-USR-004, ADR-0032 item 4). */
#[CoversClass(HandleInertiaRequests::class)]
#[CoversClass(SignedIn::class)]
#[Requirement('FR-USR-004')]
final class SignInTest extends TestCase
{
    use TenantDatabases;

    public function test_the_sign_in_page_asks_for_a_username_and_a_password_and_no_tenant(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/Login')->missing('canResetPassword')->where('auth.user', null));
    }

    #[Requirement('FR-USR-002')]
    public function test_an_account_signs_in_with_its_username_and_lands_on_its_start_page(): void
    {
        $account = AccountFactory::new()->create(['username' => 'anna.muster']);

        $this->post(route('login.store'), ['username' => 'Anna.Muster', 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($account);
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.user.username', 'anna.muster')
            ->where('auth.user.name', static fn (mixed $name): bool => is_string($name) && $name !== ''));
    }

    /** @return iterable<string, array{string, string, ?AccountStatus}> */
    public static function refusals(): iterable
    {
        yield 'wrong password' => ['anna', 'wrong-password', AccountStatus::Active];
        yield 'unknown username' => ['nobody', 'password', null];
        yield 'invited account' => ['anna', 'password', AccountStatus::Invited];
        yield 'deactivated account' => ['anna', 'password', AccountStatus::Deactivated];
        yield 'an e-mail address instead of a username' => ['anna@example.ch', 'password', AccountStatus::Active];
    }

    #[DataProvider('refusals')]
    #[Requirement('FR-USR-010')]
    #[Requirement('NFR-SEC-043')]
    public function test_every_refused_sign_in_gets_the_same_answer_and_creates_no_session(string $username, string $password, ?AccountStatus $status): void
    {
        if ($status !== null) {
            AccountFactory::new()->withStatus($status)->create(['username' => 'anna']);
        }

        $this->post(route('login.store'), ['username' => $username, 'password' => $password])
            ->assertSessionHasErrors(['username' => __('auth.failed')]);

        $this->assertGuest();
    }

    public function test_an_account_with_a_second_factor_is_asked_for_it_before_it_is_signed_in(): void
    {
        $account = AccountFactory::new()->withTwoFactor()->create();

        $this->post(route('login.store'), ['username' => $account->username, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHas('login.id', $account->id);

        $this->assertGuest();
    }

    #[Requirement('NFR-SEC-034')]
    public function test_after_five_failures_the_next_attempt_waits_even_with_the_right_password(): void
    {
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z')));
        $account = AccountFactory::new()->create();
        foreach (range(1, 6) as $ignored) {
            $this->post(route('login.store'), ['username' => $account->username, 'password' => 'wrong-password']);
        }

        $this->post(route('login.store'), ['username' => $account->username, 'password' => 'password'])
            ->assertSessionHasErrors(['username' => 'Too many login attempts. Please try again in 2 seconds.']);

        $this->assertGuest();
    }

    #[Requirement('FR-USR-008')]
    public function test_signing_out_ends_the_session(): void
    {
        $this->actingAs(AccountFactory::new()->create())->post(route('logout'))->assertRedirect(route('home'));

        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function selfServicePaths(): iterable
    {
        yield 'registration' => ['GET', '/register'];
        yield 'password reset request' => ['GET', '/forgot-password'];
        yield 'password reset by mail' => ['POST', '/forgot-password'];
        yield 'password reset form' => ['GET', '/reset-password/a-token'];
        yield 'e-mail verification' => ['GET', '/email/verify'];
    }

    #[DataProvider('selfServicePaths')]
    #[Requirement('NFR-SEC-043')]
    public function test_no_self_service_path_grants_access(string $method, string $path): void
    {
        $this->call($method, $path)->assertNotFound();
    }
}
