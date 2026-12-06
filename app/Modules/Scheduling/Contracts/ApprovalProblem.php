<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why an approval decision was refused (ADR-0056 item 3). */
enum ApprovalProblem: string
{
    case NotPermitted = 'not_permitted';
    case NotRequired = 'not_required';
    case Deleted = 'deleted';
    case Conflict = 'conflict';
    case RemarkTooLong = 'remark_too_long';

    /** The interface text that explains the refusal. */
    public function message(): string
    {
        return 'bookings.approval.problem.'.$this->value;
    }
}
