<?php

declare(strict_types=1);

namespace App\Modules\Registration\Contracts;

use DateTimeImmutable;

/**
 * A recorded registration request (FR-REG-007). The e-mail and the telephone are null for a reader
 * who may not read the contact details of requests (FR-REG-012), and when none was given.
 */
final readonly class RegistrationEntry
{
    public function __construct(
        public int $id,
        public int $booking,
        public ?int $person,
        public string $contactName,
        public ?string $contactEmail,
        public ?string $contactPhone,
        public RegistrationStatus $status,
        public DateTimeImmutable $recordedAt,
        public ?int $recordedBy,
    ) {}
}
