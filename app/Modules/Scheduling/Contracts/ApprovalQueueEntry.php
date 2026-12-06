<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * A booking waiting for a decision the account may make (ADR-0056 item 6): the groups it waits in,
 * and the hard conflicts that block approval (FR-BKG-021 criterion 4).
 */
final readonly class ApprovalQueueEntry
{
    /**
     * @param  list<ApprovalGroup>  $groups
     * @param  list<HardConflict>  $conflicts
     */
    public function __construct(
        public Booking $booking,
        public array $groups,
        public array $conflicts,
    ) {}
}
