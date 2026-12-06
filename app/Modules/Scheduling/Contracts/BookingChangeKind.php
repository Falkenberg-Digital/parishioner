<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** What a booking change event reports (ADR-0059 item 3). */
enum BookingChangeKind: string
{
    case Created = 'created';
    case Changed = 'changed';
    case Cancelled = 'cancelled';
    case Deleted = 'deleted';
    case Approval = 'approval';
    case Documents = 'documents';

    /** A conflict with another booking was detected or resolved (ADR-0069 item 4). */
    case Conflict = 'conflict';
}
