<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Settings;

use App\Adapters\Http\Administration\AccountsController;
use App\Adapters\Http\Settings\AccessTokensController;
use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Accounts\Infrastructure\Account;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The holder's access tokens page and the administrator's revocation (ADR-0045 items 6 and 7). */
#[CoversClass(AccessTokensController::class)]
#[CoversClass(AccountsController::class)]
final class AccessTokensTest extends TestCase
{
    use TenantDatabases;

    private function tokens(): AccessTokens
    {
        return $this->app->make(AccessTokens::class);
    }

    private function holder(): Account
    {
        return AccountFactory::new()->withTwoFactor()->create();
    }

    #[Requirement('NFR-SEC-017')]
    #[Requirement('NFR-SEC-019')]
    public function test_the_holder_sees_their_tokens_with_expiry_and_never_a_value(): void
    {
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z')));
        $holder = $this->holder();
        $feed = $this->tokens()->issue($holder->id, TokenKind::Feed, 'list:1', 'Kalender im Büro');
        $other = $this->tokens()->issue(AccountFactory::new()->create()->id, TokenKind::Feed, 'list:1', 'Fremd');

        $response = $this->actingAs($holder)->get(route('tokens.edit'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/AccessTokens')
            ->has('tokens', 1)
            ->where('tokens.0', ['id' => $feed->id, 'kind' => 'feed', 'label' => 'Kalender im Büro', 'createdAt' => 1_796_630_400, 'expiresAt' => 1_828_166_400, 'lastUsedAt' => null, 'state' => 'active', 'format' => null, 'uses' => 0])
            ->where('issued', null));
        self::assertStringNotContainsString($feed->value, (string) $response->getContent());
        self::assertStringNotContainsString($other->value, (string) $response->getContent());
    }

    #[Requirement('NFR-SEC-017')]
    public function test_the_holder_revokes_a_token_and_the_next_use_is_refused(): void
    {
        $holder = $this->holder();
        $feed = $this->tokens()->issue($holder->id, TokenKind::Feed, 'list:1', 'Büro');

        $this->actingAs($holder)->delete(route('tokens.destroy', $feed->id))->assertRedirect(route('tokens.edit'));

        self::assertNull($this->tokens()->authenticate($feed->value, TokenKind::Feed, 'list:1'));
        $this->get(route('tokens.edit'))->assertInertia(fn (Assert $page) => $page->where('tokens.0.state', 'revoked'));
    }

    #[Requirement('NFR-SEC-017')]
    public function test_a_token_of_another_account_is_neither_revoked_nor_rotated(): void
    {
        $owner = $this->holder();
        $feed = $this->tokens()->issue($owner->id, TokenKind::Feed, 'list:1', 'Büro');

        $this->actingAs($this->holder())->delete(route('tokens.destroy', $feed->id))->assertRedirect(route('tokens.edit'));
        $this->post(route('tokens.rotate', $feed->id))->assertRedirect(route('tokens.edit'));

        self::assertSame($owner->id, $this->tokens()->authenticate($feed->value, TokenKind::Feed, 'list:1'));
    }

    #[Requirement('NFR-SEC-019')]
    public function test_rotating_shows_the_new_value_once_in_the_response_and_not_in_the_session(): void
    {
        $holder = $this->holder();
        $feed = $this->tokens()->issue($holder->id, TokenKind::Feed, 'list:1', 'Büro');
        $value = null;

        $this->actingAs($holder)->post(route('tokens.rotate', $feed->id))->assertOk()->assertInertia(function (Assert $page) use (&$value): Assert {
            $page->component('settings/AccessTokens')->has('tokens', 2)->where('issued.value', function (string $issued) use (&$value): bool {
                $value = $issued;

                return str_starts_with($issued, 'pt_');
            });

            return $page;
        });

        self::assertIsString($value);
        self::assertSame($holder->id, $this->tokens()->authenticate($value, TokenKind::Feed, 'list:1'));
        self::assertStringNotContainsString($value, (string) json_encode(session()->all()));
        $this->get(route('tokens.edit'))->assertInertia(fn (Assert $page) => $page->where('issued', null));
    }

    #[Requirement('NFR-SEC-017')]
    public function test_ending_the_sessions_leaves_the_tokens_alone(): void
    {
        $holder = $this->holder();
        $feed = $this->tokens()->issue($holder->id, TokenKind::Feed, 'list:1', 'Büro');

        $this->actingAs($holder)->delete(route('sessions.destroy-others'));

        self::assertSame($holder->id, $this->tokens()->authenticate($feed->value, TokenKind::Feed, 'list:1'));
    }

    #[Requirement('NFR-SEC-017')]
    public function test_an_administrator_revokes_every_token_of_an_account(): void
    {
        $admin = $this->holder();
        $this->app->make(Permissions::class)->replace($admin->id, [new Grant(Permission::AdministerTenant)]);
        $holder = $this->holder();
        $tokens = [$this->tokens()->issue($holder->id, TokenKind::Feed, 'list:1', 'a'), $this->tokens()->issue($holder->id, TokenKind::Machine, 'client:1', 'b')];

        $this->actingAs($admin)->get(route('admin.accounts.show', $holder->id))->assertInertia(fn (Assert $page) => $page->where('account.activeTokens', 2));
        $this->delete(route('admin.accounts.tokens', $holder->id))->assertRedirect(route('admin.accounts.show', $holder->id));

        self::assertNull($this->tokens()->authenticate($tokens[0]->value, TokenKind::Feed, 'list:1'));
        self::assertNull($this->tokens()->authenticate($tokens[1]->value, TokenKind::Machine, 'client:1'));
        $this->get(route('admin.accounts.show', $holder->id))->assertInertia(fn (Assert $page) => $page->where('account.activeTokens', 0));
        $this->delete(route('admin.accounts.tokens', 999_999))->assertNotFound();
    }

    #[Requirement('NFR-SEC-017')]
    public function test_an_account_without_administration_cannot_revoke_anothers_tokens(): void
    {
        $holder = $this->holder();
        $feed = $this->tokens()->issue($holder->id, TokenKind::Feed, 'list:1', 'a');

        $this->actingAs($this->holder())->delete(route('admin.accounts.tokens', $holder->id))->assertForbidden();

        self::assertSame($holder->id, $this->tokens()->authenticate($feed->value, TokenKind::Feed, 'list:1'));
    }
}
