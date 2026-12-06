<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/**
 * One row of the approval history of a booking (FR-BKG-023, ADR-0056 item 4). `changed` names what a
 * reset was caused by, as the fields `start`, `end`, `rooms` and `equipment`. `conflicts` names the
 * resolved conflict records a granted approval refers to (ADR-0069 item 5).
 */
final readonly class ApprovalRecord
{
    /**
     * @param  list<string>  $changed
     * @param  list<int>  $conflicts
     */
    public function __construct(
        public ApprovalGroup $group,
        public ApprovalState $state,
        public ApprovalCause $cause,
        public ?int $account,
        public DateTimeImmutable $at,
        public ?string $remark = null,
        public array $changed = [],
        public array $conflicts = [],
    ) {}
}
