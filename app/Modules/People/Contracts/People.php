<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The people of the current tenant, as far as phase P1 needs them (ADR-0032 item 2). */
interface People
{
    /** Adds a person and returns the identifier; the number is the next free one. */
    public function register(string $firstName, string $lastName, ?string $email): int;

    /** "First Last", or null when there is no such person. */
    public function displayName(int $personId): ?string;
}
