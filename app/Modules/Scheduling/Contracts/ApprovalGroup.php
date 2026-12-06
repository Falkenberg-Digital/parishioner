<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The two approvals of a booking, each with a permission of its own (FR-BKG-018, FR-BKG-019, ADR-0056 item 1). */
enum ApprovalGroup: string
{
    case Rooms = 'rooms';
    case Equipment = 'equipment';

    public function kind(): ResourceKind
    {
        return $this === self::Rooms ? ResourceKind::Room : ResourceKind::Equipment;
    }
}
