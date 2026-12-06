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

    /**
     * Sets the account's own language, a shipped locale, or none (ADR-0038 item 2).
     *
     * @throws InvalidArgumentException when the language is not shipped
     */
    public function changeLanguage(int $account, ?string $language): void;

    /** @return list<AccountSummary> every account of the tenant, by username */
    public function all(): array;

    /** Stops the account from signing in and ends all its sessions; its grants stay (FR-USR-031, ADR-0034 item 4). */
    public function deactivate(int $account): void;

    /** Lets a deactivated account sign in again with the grants it held (FR-USR-033). */
    public function reactivate(int $account): void;

    /**
     * Deletes a deactivated account with its grants, sessions and second factor; the person and
     * everything that refers to them stay (FR-ADM-005, FR-USR-032, ADR-0037 item 5).
     *
     * @throws InvalidArgumentException when the account is not deactivated
     */
    public function delete(int $account): void;

    /**
     * Sets a new random password that the holder must change at the next sign-in, ends every session
     * and clears the sign-in delay of the account (NFR-SEC-044). Returns the password, to be handed
     * over once and never stored in clear.
     */
    public function issueOneTimePassword(int $account): string;
}
