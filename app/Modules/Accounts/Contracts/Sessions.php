<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** The sessions of the current tenant's accounts (FR-USR-006, FR-USR-007, NFR-SEC-004, ADR-0033). */
interface Sessions
{
    /**
     * The account's sessions, the most recently used first.
     *
     * @return list<SessionSummary>
     */
    public function of(int $account, string $currentSessionId): array;

    /** Ends one other session of the account; false when the handle names none of its other sessions. */
    public function end(int $account, string $handle, string $currentSessionId): bool;

    /** Ends every session of the account, and returns how many ended (FR-USR-007, NFR-SEC-043). */
    public function endAll(int $account): int;

    /** Ends every session of the account except the current one, and returns how many ended. */
    public function endOthers(int $account, string $currentSessionId): int;

    /**
     * When a signed-in session ends, or null when nobody is signed in to it.
     *
     * @param  array<array-key, mixed>  $session  the session's data
     */
    public function deadlines(array $session): ?SessionDeadlines;
}
