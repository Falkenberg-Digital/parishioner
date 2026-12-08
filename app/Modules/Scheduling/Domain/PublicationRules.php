<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * The website publication state of a booking (ADR-0098 item 10): the flag, then an area, then the
 * room approval when the tenant requires it. A blocked period, a cancelled event and a deleted
 * booking are never published. The values are those of WebPublicationState.
 */
final class PublicationRules
{
    public const string NOT_FLAGGED = 'not_flagged';

    public const string NO_AREA = 'no_area';

    public const string APPROVAL_OUTSTANDING = 'approval_outstanding';

    public const string READY = 'ready';

    /**
     * @param  string  $kind  the booking kind
     * @param  ?string  $status  the event status, null for another kind
     * @param  string  $rooms  the state of the room approval
     */
    public static function state(string $kind, ?string $status, bool $deleted, bool $flagged, bool $hasArea, string $rooms, bool $approvalRequired): string
    {
        return match (true) {
            ! $flagged || $deleted || $kind === 'blocked_period' || $status === 'cancelled' => self::NOT_FLAGGED,
            ! $hasArea => self::NO_AREA,
            $approvalRequired && $rooms === ApprovalRules::NOT_APPROVED => self::APPROVAL_OUTSTANDING,
            default => self::READY,
        };
    }

    /** The stored value of the tenant's rule: on unless it was turned off (default of OQ-017). */
    public static function required(?string $stored): bool
    {
        return $stored !== '0';
    }
}
