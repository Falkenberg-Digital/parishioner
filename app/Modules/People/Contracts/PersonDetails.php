<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * A person as one account may read them (FR-DIR-020, FR-DIR-029, NFR-PRIV-004): the contact details
 * are null when the account may not read them, and the history is null for an account without the
 * directory permission (FR-DIR-036).
 */
final readonly class PersonDetails
{
    /** @param list<int> $groups the person groups the person is a member of */
    public function __construct(
        public int $id,
        public int $number,
        public PersonName $name,
        public ?string $abbreviation,
        public ?int $colourTag,
        public ?string $function,
        public ?string $profession,
        public Visibility $visibility,
        public bool $archived,
        public array $groups,
        public ?ContactDetails $contact,
        public ?PersonHistory $history,
    ) {}

    /** What dense views show of the person: the abbreviation, or else the name (FR-DIR-007). */
    public function short(): string
    {
        return $this->abbreviation ?? $this->name->display();
    }
}
