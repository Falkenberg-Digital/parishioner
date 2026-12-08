<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * What an account with the directory permission enters for a person (FR-DIR-023, FR-DIR-024):
 * every attribute but the display number, which the directory assigns, and the history.
 */
final readonly class PersonDraft
{
    /** @param list<int> $groups the person groups the person is a member of */
    public function __construct(
        public string $given,
        public string $family,
        public ?string $abbreviation = null,
        public ?int $colourTag = null,
        public ?string $function = null,
        public ?string $profession = null,
        public ContactDetails $contact = new ContactDetails,
        public Visibility $visibility = new Visibility,
        public bool $archived = false,
        public array $groups = [],
    ) {}
}
