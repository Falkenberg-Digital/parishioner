<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use DateTimeImmutable;

/**
 * One change notice as its recipient reads it (FR-NTF-003, FR-NTF-004, ADR-0096 item 4): the
 * booking, the revision, the kind of change, who made it and when, and the changed attributes the
 * recipient may read with their new values, by their names in the booking draft.
 */
final readonly class Notice
{
    /** @param array<string, mixed> $changes */
    public function __construct(
        public int $id,
        public int $booking,
        public int $revision,
        public string $change,
        public array $changes,
        public ?int $author,
        public DateTimeImmutable $at,
        public bool $read,
    ) {}
}
