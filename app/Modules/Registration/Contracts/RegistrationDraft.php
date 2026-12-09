<?php

declare(strict_types=1);

namespace App\Modules\Registration\Contracts;

/** A registration request as the office types it (FR-REG-007): the contact name is required. */
final readonly class RegistrationDraft
{
    public function __construct(
        public string $contactName,
        public string $contactEmail = '',
        public string $contactPhone = '',
        public ?int $person = null,
    ) {}
}
