<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use InvalidArgumentException;

/** Invitations to open an account (FR-USR-029, FR-USR-030, ADR-0037). */
interface Invitations
{
    public const array LANGUAGES = ['en', 'de', 'fr', 'it'];

    /**
     * Invites a person who holds no account, in one of `LANGUAGES`, and has the mail sent. An open
     * invitation of the person is withdrawn. Returns the invitation's identifier.
     *
     * @throws InvalidArgumentException when the person holds an account or the language is not shipped
     */
    public function invite(int $personId, string $language, ?int $invitedBy): int;

    /**
     * Adds a new person to the directory and invites them, in one transaction (ADR-0037 item 1).
     *
     * @throws InvalidArgumentException when the language is not shipped
     */
    public function inviteNewPerson(string $firstName, string $lastName, string $email, string $language, ?int $invitedBy): int;

    /** How many days an invitation link can be used, as the invitation mail says. */
    public function lifetimeDays(): int;

    /** @return list<InvitationSummary> the newest invitation of each person who holds no account, newest first */
    public function pending(): array;

    /** Withdraws an open invitation; any other is left as it is. */
    public function withdraw(int $invitation): void;

    /**
     * Withdraws the invitation and invites its person again in the same language.
     *
     * @throws InvalidArgumentException when there is no such invitation or its person holds an account
     */
    public function sendAgain(int $invitation, ?int $invitedBy): int;

    /** The open invitation of a token, or null. */
    public function forToken(string $token): ?InvitationSummary;

    /**
     * Opens the person's account with the username and password, as active and without permissions,
     * and closes the invitation. Returns why the username or the password is refused; an empty
     * list means the account is open.
     *
     * @return list<UsernameProblem|PasswordProblem>
     *
     * @throws InvitationNotValid when the token names no open invitation
     */
    public function accept(string $token, string $username, string $password): array;
}
