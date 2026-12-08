<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * A person as public output may show them (FR-DIR-031): the name and the published profession,
 * never a contact detail or anything else of the record.
 */
final readonly class PublicPerson
{
    public function __construct(public int $id, public PersonName $name, public ?string $profession) {}

    /** @return array{name: string, profession: string|null} */
    public function toArray(): array
    {
        return ['name' => $this->name->display(), 'profession' => $this->profession];
    }
}
