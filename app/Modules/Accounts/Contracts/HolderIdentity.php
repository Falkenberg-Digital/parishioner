<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * What identifies the person who holds an account, which a password must not equal (NFR-SEC-007).
 * The People module provides it, so Accounts needs to know nothing of people.
 */
interface HolderIdentity
{
    /** @return list<string> the person's name and e-mail addresses */
    public function identifiersOf(int $personId): array;
}
