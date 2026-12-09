<?php

declare(strict_types=1);

namespace App\Modules\Registration\Contracts;

use DateTimeImmutable;

/**
 * The registration requests of one booking as one reader sees them (FR-REG-011, FR-REG-012): oldest
 * first, the number per status, and what the reader may do.
 */
final readonly class RegistrationList
{
    /**
     * @param  list<RegistrationEntry>  $entries
     * @param  array<string, int>  $counts  by status value, every status named
     */
    public function __construct(
        public int $booking,
        public ?DateTimeImmutable $deadline,
        public ?int $contact,
        public array $entries,
        public array $counts,
        public bool $mayRecord,
        public bool $mayChange,
        public bool $readsContacts,
    ) {}
}
