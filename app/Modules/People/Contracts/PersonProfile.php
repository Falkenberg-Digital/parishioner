<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * A person as one account may see them (NFR-SEC-016, ADR-0044): the contact fields are null when the
 * account may not see them, and then absent from every response built from this record.
 */
final readonly class PersonProfile
{
    public function __construct(public int $id, public PersonName $name, public ?ContactData $contact) {}

    /**
     * The fields for a response; the contact fields only when the account may see them.
     *
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name->display(), ...($this->contact?->toArray() ?? [])];
    }
}
