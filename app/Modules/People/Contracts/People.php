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

    /**
     * The names of many people in one query, by person; an unknown person is missing.
     *
     * @param  list<int>  $personIds
     * @return array<int, PersonName>
     */
    public function names(array $personIds): array;

    /**
     * Every person of the directory, by person, to choose from where a booking names a person.
     *
     * @return array<int, PersonName>
     */
    public function everyone(): array;

    /**
     * The person as the viewing account may see them: with the contact fields only when the account
     * holds the contact-data permission or is the person's own account (ADR-0044); null when there
     * is no such person.
     */
    public function profile(int $personId, int $viewer): ?PersonProfile;
}
