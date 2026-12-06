<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * A role assignment or a service on an event (FR-EVT-015, FR-EVT-016, ADR-0052 items 2 to 4): an
 * entry of the role or service catalog, the person who holds or answers for it, or none, and an
 * internal note. On a stored booking a note that was not given is null.
 */
final readonly class BookingAssignment
{
    public function __construct(
        public int $entry,
        public ?int $person = null,
        public ?string $note = null,
    ) {}
}
