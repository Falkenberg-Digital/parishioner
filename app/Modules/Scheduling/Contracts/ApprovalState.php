<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The state of the room approval or of the equipment approval of a booking (FR-BKG-020, ADR-0056 item 2). */
#[CatalogEnumeration('Approval state')]
enum ApprovalState: string
{
    case Approved = 'approved';
    case ApprovedWithConflict = 'approved_with_conflict';
    case ApprovedWithTightTurnaround = 'approved_with_tight_turnaround';
    case NotApproved = 'not_approved';
    case NotRequired = 'not_required';
}
