<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/**
 * A question for availability (FR-BKG-013): a span, the rooms and equipment, the kind and status the
 * booking would have (a cancelled rental asks with the status cancelled, ADR-0057 item 4), and the
 * booking being edited, which is left out of the answer.
 */
final readonly class AvailabilityQuery
{
    /**
     * @param  list<int>  $rooms
     * @param  list<int>  $equipment
     */
    public function __construct(
        public DateTimeImmutable $from,
        public DateTimeImmutable $until,
        public array $rooms,
        public array $equipment = [],
        public BookingKind $kind = BookingKind::Event,
        public ?EventStatus $status = EventStatus::Confirmed,
        public ?int $excluding = null,
    ) {}
}
