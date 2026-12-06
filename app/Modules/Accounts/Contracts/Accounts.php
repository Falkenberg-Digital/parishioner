<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use InvalidArgumentException;

/** The accounts of the current tenant (FR-USR-001, FR-USR-004, FR-USR-009, FR-USR-034). */
interface Accounts
{
    /**
     * Opens an account for a person who holds none, with a username and a password that pass the
     * policy. Returns its identifier.
     *
     * @throws InvalidArgumentException when the person already holds an account, the username is
     *                                  refused or the password breaks the policy
     */
    public function open(int $personId, string $username, string $password, AccountStatus $status): int;

    public function find(int $account): ?AccountSummary;

    public function findByUsername(string $username): ?AccountSummary;

    /** The account's new username, or the reason it is refused; nothing else of the account changes. */
    public function changeUsername(int $account, string $username): ?UsernameProblem;

    /**
     * Sets a new password that passes the policy (NFR-SEC-007); the caller has checked the current
     * one (FR-USR-009). Returns the problems of the new password; an empty list means it is stored.
     *
     * @return list<PasswordProblem>
     */
    public function changePassword(int $account, string $newPassword): array;
}
