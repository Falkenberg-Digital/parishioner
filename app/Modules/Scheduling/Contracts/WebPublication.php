<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The website publication state of bookings and the tenant's rule that room approval comes before
 * web publication (FR-ADM-028, FR-BKG-022, FR-PUB-051, ADR-0098 items 9 and 10). The rule is on until
 * an administrator turns it off; a change is audited and applies from the next read. Approval gates
 * the website only.
 */
interface WebPublication
{
    public function requiresRoomApproval(): bool;

    public function setRequiresRoomApproval(bool $required): void;

    public function state(Booking $booking): WebPublicationState;

    /**
     * @param  list<Booking>  $bookings
     * @return array<int, WebPublicationState> by booking
     */
    public function states(array $bookings): array;
}
