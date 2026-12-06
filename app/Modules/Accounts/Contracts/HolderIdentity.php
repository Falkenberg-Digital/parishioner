<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * What identifies the person who holds an account, which a password must not equal (NFR-SEC-007),
 * and where an invitation is mailed (ADR-0037). The People module provides it, so Accounts needs to
 * know nothing of people.
 */
interface HolderIdentity
{
    /** @return list<string> the person's name and e-mail addresses */
    public function identifiersOf(int $personId): array;

    /** "First Last", or null when there is no such person. */
    public function nameOf(int $personId): ?string;

    /** The person's e-mail address, or null when they have none. */
    public function emailOf(int $personId): ?string;

    /** Adds a person to the directory, to be invited (ADR-0037 item 1), and returns the identifier. */
    public function register(string $firstName, string $lastName, ?string $email): int;
}
