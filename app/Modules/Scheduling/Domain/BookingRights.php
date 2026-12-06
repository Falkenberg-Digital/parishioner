<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * Who edits a booking (ADR-0051 item 2): its creator or organizer with edit-own for one of its
 * parishes; edit-all for the whole tenant on every booking; edit-all for some parishes on the events
 * of those parishes.
 */
final class BookingRights
{
    /**
     * @param  bool  $own  the account created the booking or its person organizes it
     * @param  bool  $ownReach  edit-own reaches one of the booking's parishes
     * @param  bool  $allTenant  edit-all reaches the whole tenant
     * @param  bool  $allReach  edit-all reaches one of the booking's parishes
     */
    public static function mayEdit(bool $event, bool $own, bool $ownReach, bool $allTenant, bool $allReach): bool
    {
        return $allTenant || ($own && $ownReach) || ($event && $allReach);
    }
}
