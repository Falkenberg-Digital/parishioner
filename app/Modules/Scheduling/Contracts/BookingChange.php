<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/**
 * One committed change of a booking, as its change event carries it (ADR-0059 item 4). `changes`
 * maps each changed attribute, by its name in the booking draft, to its value before and after the
 * change; a link is the sorted list of its ids, a catalog entry, a person or a resource its id.
 */
final readonly class BookingChange
{
    /** @param array<string, array{mixed, mixed}> $changes */
    public function __construct(
        public int $booking,
        public int $revision,
        public BookingKind $kind,
        public BookingChangeKind $change,
        public array $changes,
        public ?int $account,
        public DateTimeImmutable $at,
    ) {}
}
