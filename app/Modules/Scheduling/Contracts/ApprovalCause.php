<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Why an approval changed (ADR-0056 item 4): a decision of an approver, a reset by a change to the
 * span or the resources, or a change of whether approval is needed at all.
 */
enum ApprovalCause: string
{
    case Decision = 'decision';
    case Reset = 'reset';
    case Requirement = 'requirement';
}
