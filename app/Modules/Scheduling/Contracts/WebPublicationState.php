<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Whether a booking may be published on the tenant's website, computed when it is read (FR-PUB-049,
 * FR-PUB-051, FR-BKG-022, ADR-0098 item 10). Only a booking that is ready is given to public output.
 */
enum WebPublicationState: string
{
    /** The website flag is off, or the booking is a blocked period, cancelled or deleted. */
    case NotFlagged = 'not_flagged';
    /** Flagged, but without a publication area (FR-PUB-044). */
    case NoArea = 'no_area';
    /** Flagged with an area, but the tenant requires room approval and it is not granted. */
    case ApprovalOutstanding = 'approval_outstanding';
    case Ready = 'ready';
}
