<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The change that removed a conflict (FR-BKG-035 criterion 2, ADR-0069 item 3). */
enum ConflictResolution: string
{
    case ChangedTime = 'changed_time';
    case ChangedResource = 'changed_resource';
    case Cancelled = 'cancelled';
    case RemovedBlockedPeriod = 'removed_blocked_period';
    case Deleted = 'deleted';
    case Other = 'other';
}
