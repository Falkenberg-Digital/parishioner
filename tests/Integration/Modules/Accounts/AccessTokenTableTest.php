<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Accounts;

use App\Modules\Accounts\Contracts\AccessTokens;
use App\Modules\Accounts\Contracts\AccountStatus;
use App\Modules\Accounts\Contracts\IssuedToken;
use App\Modules\Accounts\Contracts\ScopedToken;
use App\Modules\Accounts\Contracts\TokenKind;
use App\Modules\Accounts\Contracts\TokenState;
use App\Modules\Accounts\Contracts\TokenSummary;
use App\Modules\Accounts\Contracts\TokenUse;
use App\Modules\Accounts\Infrastructure\AccessTokenTable;
use App\Modules\Accounts\Infrastructure\Account;
use App\Platform\Audit\AuditFilter;
use App\Platform\Audit\AuditTrail;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** Access tokens: hash only, bound to kind and scope, revocable, expiring and rotated (ADR-0045, ADR-0046). */
#[CoversClass(AccessTokenTable::class)]
#[CoversClass(TokenKind::class)]
#[CoversClass(IssuedToken::class)]
#[CoversClass(TokenSummary::class)]
#[CoversClass(TokenUse::class)]
#[CoversClass(ScopedToken::class)]
final class AccessTokenTableTest extends TestCase
{
    use TenantDatabases;

    private FrozenClock $clock;

    private Account $holder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'));
        $this->app->instance(Clock::class, $this->clock);
        $this->holder = AccountFactory::new()->create();
    }

    private function tokens(): AccessTokens
    {
        return $this->app->make(AccessTokens::class);
    }

    private function forward(string $interval): void
    {
        $this->clock->advance(new DateInterval($interval));
    }

    /** @return list<string> */
    private function audited(): array
    {
        return array_map(static fn ($record): string => $record->action, $this->app->make(AuditTrail::class)->search(new AuditFilter, 1, 50)->records);
    }

    #[Requirement('NFR-SEC-017')]
    #[Requirement('NFR-SEC-019')]
    public function test_a_token_is_random_stored_only_as_its_hash_and_answers_its_account(): void
    {
        $first = $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:12', 'Kalender im Büro');
        $second = $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:12', 'Telefon');

        self::assertMatchesRegularExpression('/^pt_[A-Za-z0-9_-]{43}$/', $first->value);
        self::assertNotSame($first->value, $second->value);
        self::assertSame(1, DB::table('access_tokens')->where('token_hash', hash('sha256', $first->value))->count());
        self::assertSame(0, DB::table('access_tokens')->where('token_hash', $first->value)->orWhere('label', $first->value)->count());
        self::assertSame($this->holder->id, $this->tokens()->authenticate($first->value, TokenKind::Feed, 'list:12'));
        self::assertSame((new DateTimeImmutable('2027-12-07T08:00:00Z'))->getTimestamp(), $first->expiresAt);
        self::assertStringNotContainsString($first->value, print_r($first, true));
        self::assertSame(['tokens.issued', 'tokens.issued'], $this->audited());
    }

    /** @return iterable<string, array{TokenKind, string}> */
    public static function lifetimes(): iterable
    {
        yield 'a feed' => [TokenKind::Feed, '2027-12-07T08:00:00Z'];
        yield 'a personal page' => [TokenKind::PersonalPage, '2027-03-07T08:00:00Z'];
        yield 'a machine client' => [TokenKind::Machine, '2027-01-06T08:00:00Z'];
    }

    #[DataProvider('lifetimes')]
    #[Requirement('NFR-SEC-019')]
    public function test_every_token_expires_after_the_lifetime_of_its_kind_and_is_then_refused(TokenKind $kind, string $expires): void
    {
        $token = $this->tokens()->issue($this->holder->id, $kind, 'scope', 'label');

        self::assertSame((new DateTimeImmutable($expires))->getTimestamp(), $token->expiresAt);
        $this->clock->advance((new DateTimeImmutable('2026-12-07T08:00:00Z'))->diff((new DateTimeImmutable($expires))->modify('-1 second')));
        self::assertSame($this->holder->id, $this->tokens()->authenticate($token->value, $kind, 'scope'));
        $this->forward('PT1S');
        self::assertNull($this->tokens()->authenticate($token->value, $kind, 'scope'));
        self::assertSame(TokenState::Expired, $this->tokens()->of($this->holder->id)[0]->state);
    }

    #[Requirement('NFR-SEC-018')]
    public function test_a_token_is_refused_for_another_kind_another_scope_or_a_changed_value(): void
    {
        $token = $this->tokens()->issue($this->holder->id, TokenKind::PersonalPage, 'person:7', 'Meine Einsätze');

        self::assertNull($this->tokens()->authenticate($token->value, TokenKind::Feed, 'person:7'));
        self::assertNull($this->tokens()->authenticate($token->value, TokenKind::PersonalPage, 'person:8'));
        self::assertNull($this->tokens()->authenticate($token->value.'x', TokenKind::PersonalPage, 'person:7'));
        self::assertNull($this->tokens()->authenticate(substr($token->value, 3), TokenKind::PersonalPage, 'person:7'));
        self::assertNull($this->tokens()->authenticate('', TokenKind::PersonalPage, 'person:7'));
        self::assertSame($this->holder->id, $this->tokens()->authenticate($token->value, TokenKind::PersonalPage, 'person:7'));
    }

    #[Requirement('NFR-SEC-018')]
    public function test_a_token_of_an_account_that_is_not_active_is_refused_and_works_again_after_reactivation(): void
    {
        $token = $this->tokens()->issue($this->holder->id, TokenKind::Machine, 'client:1', 'Sync');

        Account::query()->whereKey($this->holder->id)->update(['status' => AccountStatus::Deactivated]);
        self::assertNull($this->tokens()->authenticate($token->value, TokenKind::Machine, 'client:1'));
        Account::query()->whereKey($this->holder->id)->update(['status' => AccountStatus::Active]);
        self::assertSame($this->holder->id, $this->tokens()->authenticate($token->value, TokenKind::Machine, 'client:1'));
    }

    #[Requirement('NFR-SEC-017')]
    public function test_the_holder_lists_tokens_newest_first_with_their_use_and_revokes_one(): void
    {
        $feed = $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:1', 'Büro');
        $this->forward('PT1H');
        $page = $this->tokens()->issue($this->holder->id, TokenKind::PersonalPage, 'person:2', 'Seite');
        $this->forward('PT1H');
        $this->tokens()->authenticate($feed->value, TokenKind::Feed, 'list:1');
        $other = AccountFactory::new()->create();

        $list = $this->tokens()->of($this->holder->id);
        self::assertSame([$page->id, $feed->id], array_map(static fn (TokenSummary $token): int => $token->id, $list));
        self::assertSame([null, $this->clock->now()->getTimestamp()], [$list[0]->lastUsedAt, $list[1]->lastUsedAt]);
        self::assertSame(['Seite', TokenKind::PersonalPage, TokenState::Active], [$list[0]->label, $list[0]->kind, $list[0]->state]);
        self::assertSame(2, $this->tokens()->activeCount($this->holder->id));

        self::assertFalse($this->tokens()->revoke($other->id, $feed->id), 'Another account revoked a token that is not its own.');
        self::assertTrue($this->tokens()->revoke($this->holder->id, $feed->id));
        self::assertFalse($this->tokens()->revoke($this->holder->id, $feed->id));
        self::assertNull($this->tokens()->authenticate($feed->value, TokenKind::Feed, 'list:1'));
        self::assertSame(TokenState::Revoked, $this->tokens()->of($this->holder->id)[1]->state);
        self::assertSame(1, $this->tokens()->activeCount($this->holder->id));
        self::assertSame([], $this->tokens()->of($other->id));
    }

    #[Requirement('NFR-SEC-019')]
    public function test_rotating_a_feed_token_issues_a_new_one_and_keeps_the_old_one_for_a_day(): void
    {
        $old = $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:3', 'Büro');
        $this->forward('P30D');

        $new = $this->tokens()->rotate($this->holder->id, $old->id);

        self::assertNotNull($new);
        self::assertNotSame($old->value, $new->value);
        self::assertSame($this->clock->now()->modify('+12 months')->getTimestamp(), $new->expiresAt);
        self::assertSame($this->holder->id, $this->tokens()->authenticate($new->value, TokenKind::Feed, 'list:3'));
        self::assertSame($this->holder->id, $this->tokens()->authenticate($old->value, TokenKind::Feed, 'list:3'));
        $this->forward('PT23H59M59S');
        self::assertSame($this->holder->id, $this->tokens()->authenticate($old->value, TokenKind::Feed, 'list:3'));
        $this->forward('PT1S');
        self::assertNull($this->tokens()->authenticate($old->value, TokenKind::Feed, 'list:3'));
        self::assertSame($this->holder->id, $this->tokens()->authenticate($new->value, TokenKind::Feed, 'list:3'));
        self::assertSame('Büro', $this->tokens()->of($this->holder->id)[0]->label);
        self::assertSame($new->id, DB::table('access_tokens')->where('id', $old->id)->value('replaced_by'));
        self::assertContains('tokens.rotated', $this->audited());
    }

    #[Requirement('NFR-SEC-019')]
    public function test_rotation_never_extends_the_old_token_beyond_its_own_expiry(): void
    {
        $old = $this->tokens()->issue($this->holder->id, TokenKind::Machine, 'client:1', 'Sync');
        $this->forward('P29DT12H');

        $this->tokens()->rotate($this->holder->id, $old->id);

        $this->forward('PT12H');
        self::assertNull($this->tokens()->authenticate($old->value, TokenKind::Machine, 'client:1'));
    }

    #[Requirement('NFR-SEC-019')]
    public function test_rotating_a_personal_page_token_stops_the_old_one_at_once(): void
    {
        $old = $this->tokens()->issue($this->holder->id, TokenKind::PersonalPage, 'person:7', 'Seite');

        $new = $this->tokens()->rotate($this->holder->id, $old->id);

        self::assertNotNull($new);
        self::assertNull($this->tokens()->authenticate($old->value, TokenKind::PersonalPage, 'person:7'));
        self::assertSame($this->holder->id, $this->tokens()->authenticate($new->value, TokenKind::PersonalPage, 'person:7'));
        self::assertNull($this->tokens()->rotate($this->holder->id, $old->id), 'A replaced token was rotated again.');
        self::assertNull($this->tokens()->rotate(AccountFactory::new()->create()->id, $new->id), 'Another account rotated a token that is not its own.');
    }

    #[Requirement('NFR-SEC-017')]
    public function test_an_administrator_revokes_every_token_of_an_account_and_deleting_the_account_removes_them(): void
    {
        $tokens = [
            $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:1', 'a'),
            $this->tokens()->issue($this->holder->id, TokenKind::Machine, 'client:1', 'b'),
        ];
        $kept = $this->tokens()->issue(AccountFactory::new()->create()->id, TokenKind::Feed, 'list:1', 'c');

        self::assertSame(2, $this->tokens()->revokeAll($this->holder->id));
        self::assertSame(0, $this->tokens()->revokeAll($this->holder->id));
        self::assertNull($this->tokens()->authenticate($tokens[0]->value, TokenKind::Feed, 'list:1'));
        self::assertNull($this->tokens()->authenticate($tokens[1]->value, TokenKind::Machine, 'client:1'));
        self::assertNotNull($this->tokens()->authenticate($kept->value, TokenKind::Feed, 'list:1'));

        $this->holder->delete();
        self::assertSame(1, DB::table('access_tokens')->count());
    }

    public function test_the_scope_and_label_have_one_to_a_hundred_characters(): void
    {
        $this->tokens()->issue($this->holder->id, TokenKind::Feed, str_repeat('s', 100), str_repeat('ä', 100));

        $this->expectException(InvalidArgumentException::class);
        $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:1', '');
    }

    public function test_a_scope_over_a_hundred_characters_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->tokens()->issue($this->holder->id, TokenKind::Feed, str_repeat('s', 101), 'label');
    }

    #[Requirement('FR-LST-079')]
    #[Requirement('NFR-SEC-018')]
    public function test_a_presented_token_names_what_it_was_issued_for_and_nothing_for_another_kind(): void
    {
        $issued = $this->tokens()->issue($this->holder->id, TokenKind::PersonalPage, 'person:7', 'Page');

        $use = $this->tokens()->identify($issued->value, TokenKind::PersonalPage);
        self::assertEquals(new TokenUse($this->holder->id, 'person:7', $issued->expiresAt, $issued->id), $use);
        self::assertNull($this->tokens()->identify($issued->value, TokenKind::Feed));
        self::assertNull($this->tokens()->identify($issued->value.'x', TokenKind::PersonalPage));
        self::assertNull($this->tokens()->identify('person:7', TokenKind::PersonalPage));
        self::assertSame($this->clock->now()->getTimestamp(), $this->tokens()->of($this->holder->id)[0]->lastUsedAt);

        $this->tokens()->revoke($this->holder->id, $issued->id);
        self::assertNull($this->tokens()->identify($issued->value, TokenKind::PersonalPage));
    }

    #[Requirement('FR-LST-078')]
    #[Requirement('FR-LST-080')]
    #[Requirement('FR-USR-026')]
    public function test_a_scope_has_one_working_token_when_it_is_issued_alone_and_is_revoked_whoever_issued_it(): void
    {
        $other = AccountFactory::new()->create();
        $first = $this->tokens()->issueOnly($this->holder->id, TokenKind::PersonalPage, 'person:7', 'Page');
        $elsewhere = $this->tokens()->issueOnly($this->holder->id, TokenKind::PersonalPage, 'person:8', 'Page');
        $feed = $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'person:7', 'Feed');
        $this->forward('PT1M');
        $second = $this->tokens()->issueOnly($other->id, TokenKind::PersonalPage, 'person:7', 'Page');

        // The earlier token of the scope stops at once; other scopes and kinds are not touched.
        self::assertNotSame($first->value, $second->value);
        self::assertNull($this->tokens()->identify($first->value, TokenKind::PersonalPage));
        self::assertSame($other->id, $this->tokens()->authenticate($second->value, TokenKind::PersonalPage, 'person:7'));
        self::assertNotNull($this->tokens()->identify($elsewhere->value, TokenKind::PersonalPage));
        self::assertNotNull($this->tokens()->identify($feed->value, TokenKind::Feed));

        $working = $this->tokens()->working(TokenKind::PersonalPage);
        self::assertSame([[$second->id, $other->id, 'person:7', true], [$elsewhere->id, $this->holder->id, 'person:8', true]], array_map(
            static fn (ScopedToken $token): array => [$token->id, $token->account, $token->scope, $token->issuerActive],
            $working,
        ));
        self::assertSame($second->expiresAt, $working[0]->expiresAt);
        self::assertSame($this->clock->now()->getTimestamp(), $working[0]->createdAt);
        self::assertSame([$elsewhere->id], array_map(static fn (ScopedToken $token): int => $token->id, $this->tokens()->working(TokenKind::PersonalPage, 'person:8')));

        // A token whose issuer is not active is listed as one that does not work.
        DB::table('accounts')->where('id', $other->id)->update(['status' => AccountStatus::Deactivated->value]);
        self::assertFalse($this->tokens()->working(TokenKind::PersonalPage, 'person:7')[0]->issuerActive);

        self::assertSame(1, $this->tokens()->revokeScope(TokenKind::PersonalPage, 'person:7'));
        self::assertSame(0, $this->tokens()->revokeScope(TokenKind::PersonalPage, 'person:7'));
        self::assertSame([], $this->tokens()->working(TokenKind::PersonalPage, 'person:7'));
        self::assertNotNull($this->tokens()->identify($feed->value, TokenKind::Feed));
        self::assertContains('tokens.revoked', $this->audited());
    }

    #[Requirement('FR-LST-080')]
    #[Requirement('NFR-SEC-019')]
    public function test_a_personal_page_token_lives_as_long_as_the_tenant_allows(): void
    {
        self::assertSame(90, $this->tokens()->personalPageDays());
        self::assertFalse($this->tokens()->setPersonalPageDays(0));
        self::assertFalse($this->tokens()->setPersonalPageDays(366));
        self::assertSame(90, $this->tokens()->personalPageDays());
        $before = $this->tokens()->issue($this->holder->id, TokenKind::PersonalPage, 'person:7', 'Page');

        self::assertTrue($this->tokens()->setPersonalPageDays(365));
        self::assertTrue($this->tokens()->setPersonalPageDays(10));
        self::assertSame(10, $this->tokens()->personalPageDays());
        $after = $this->tokens()->issue($this->holder->id, TokenKind::PersonalPage, 'person:8', 'Page');
        $feed = $this->tokens()->issue($this->holder->id, TokenKind::Feed, 'list:1', 'Feed');

        // The setting counts for tokens issued after it, and for personal pages only.
        $now = $this->clock->now();
        self::assertSame($now->modify('+90 days')->getTimestamp(), $before->expiresAt);
        self::assertSame($now->modify('+10 days')->getTimestamp(), $after->expiresAt);
        self::assertSame($now->modify('+12 months')->getTimestamp(), $feed->expiresAt);
        $this->forward('P10D');
        self::assertNull($this->tokens()->identify($after->value, TokenKind::PersonalPage));
        self::assertNotNull($this->tokens()->identify($before->value, TokenKind::PersonalPage));
        // A rotated personal page token takes the tenant's days too.
        $rotated = $this->tokens()->rotate($this->holder->id, $before->id);
        self::assertSame($this->clock->now()->modify('+10 days')->getTimestamp(), $rotated?->expiresAt);
    }
}
