<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\EventStatus;
use App\Modules\Scheduling\Contracts\WebPublicationState;

/**
 * The website publication state of a booking (ADR-0098 item 10): the flag, then an area, then the
 * room approval when the tenant requires it. A blocked period, a cancelled event and a deleted
 * booking are never published.
 */
final class PublicationRules
{
    /** @param  list<int>  $areas */
    public static function state(BookingKind $kind, ?EventStatus $status, bool $deleted, bool $flagged, array $areas, ApprovalState $rooms, bool $approvalRequired): WebPublicationState
    {
        return match (true) {
            ! $flagged || $deleted || $kind === BookingKind::BlockedPeriod || $status === EventStatus::Cancelled => WebPublicationState::NotFlagged,
            $areas === [] => WebPublicationState::NoArea,
            $approvalRequired && $rooms === ApprovalState::NotApproved => WebPublicationState::ApprovalOutstanding,
            default => WebPublicationState::Ready,
        };
    }

    /** The stored value of the tenant's rule: on unless it was turned off (default of OQ-017). */
    public static function required(?string $stored): bool
    {
        return $stored !== '0';
    }
}
