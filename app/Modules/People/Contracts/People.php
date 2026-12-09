<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The people of the current tenant as other modules need them (ADR-0032 item 2): names to show,
 * whom to offer in a selection, and a person as one account may see them. The directory itself is
 * `Directory` (ADR-0092).
 */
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
     * What dense views show of many people (FR-DIR-007, INT-EXP-004): each person's abbreviation, or
     * else the name; an unknown person is missing.
     *
     * @param  list<int>  $personIds
     * @return array<int, string>
     */
    public function abbreviations(array $personIds): array;

    /**
     * Every person of the directory, archived ones too, by person: what a booking may name and a
     * search may find (FR-DIR-027).
     *
     * @return array<int, PersonName>
     */
    public function everyone(): array;

    /**
     * The persons a control offers to choose from, by family and given name: every person that is
     * not archived, and the listed ones whatever their state, which a record already names
     * (FR-DIR-005).
     *
     * @param  list<int>  $keep
     * @return array<int, PersonName>
     */
    public function selectable(array $keep = []): array;

    /**
     * The person as the viewing account may see them: with the contact fields only when the account
     * holds the contact-data permission or is the person's own account (ADR-0044); null when there
     * is no such person.
     */
    public function profile(int $personId, int $viewer): ?PersonProfile;
}
