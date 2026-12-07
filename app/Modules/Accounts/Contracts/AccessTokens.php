<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * Access tokens for feeds, personal pages and machine clients (NFR-SEC-017 to NFR-SEC-019, ADR-0045).
 * A token proves only that its account issued it for this kind and scope; the consumer checks the
 * account's grants on every request.
 */
interface AccessTokens
{
    public const int MAX_PERSONAL_PAGE_DAYS = 365;

    /** Issues a token for the account, bound to the kind and an opaque scope chosen by the consumer. */
    public function issue(int $account, TokenKind $kind, string $scope, string $label): IssuedToken;

    /**
     * The issuing account, or null when the token is unknown, revoked, expired, of another kind or
     * scope, or its account is not active. Records the use.
     */
    public function authenticate(string $token, TokenKind $kind, string $scope): ?int;

    /**
     * The account's tokens, newest first, without their values.
     *
     * @return list<TokenSummary>
     */
    public function of(int $account): array;

    /** Revokes one of the account's own tokens; false when there is no such active token. */
    public function revoke(int $account, int $token): bool;

    /**
     * Replaces one of the account's own active tokens with a new one of the same kind, scope and
     * label; the previous one ends after the kind's overlap. Null when there is no such active token.
     */
    public function rotate(int $account, int $token): ?IssuedToken;

    /** Revokes every token of the account (an administrator's action); returns how many. */
    public function revokeAll(int $account): int;

    /** How many of the account's tokens still work. */
    public function activeCount(int $account): int;

    /**
     * What a presented token of the kind was issued for, when the consumer knows the scope only
     * from the token (ADR-0084 item 1); null under the conditions of `authenticate`. Records the use.
     */
    public function identify(string $token, TokenKind $kind): ?TokenUse;

    /**
     * The tokens of the kind that are neither revoked nor expired, newest first; with a scope, those
     * of that scope only.
     *
     * @return list<ScopedToken>
     */
    public function working(TokenKind $kind, ?string $scope = null): array;

    /**
     * Issues a token as `issue` does and revokes every other working token of the kind and scope,
     * whichever account issued it, in one step (ADR-0084 item 3).
     */
    public function issueOnly(int $account, TokenKind $kind, string $scope, string $label): IssuedToken;

    /** Revokes every working token of the kind and scope, whichever account issued it; returns how many (ADR-0084 items 3 and 4). */
    public function revokeScope(TokenKind $kind, string $scope): int;

    /** The days a personal page token lives from its issue in the current tenant (ADR-0084 item 5). */
    public function personalPageDays(): int;

    /** Sets those days for tokens issued from now on; false when they are not between 1 and MAX_PERSONAL_PAGE_DAYS. */
    public function setPersonalPageDays(int $days): bool;
}
