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
}
