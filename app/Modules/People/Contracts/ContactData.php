<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The contact fields of a person, given only to an account that may see them (NFR-SEC-016, ADR-0044). */
final readonly class ContactData
{
    public function __construct(public ?string $email) {}

    /** @return array{email: string|null} */
    public function toArray(): array
    {
        return ['email' => $this->email];
    }
}
