<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** A refused decision, with the hard conflicts that block approval (FR-BKG-021 criterion 1). */
final readonly class ApprovalRefusal
{
    /** @param list<HardConflict> $conflicts */
    public function __construct(
        public ApprovalProblem $problem,
        public array $conflicts = [],
    ) {}
}
