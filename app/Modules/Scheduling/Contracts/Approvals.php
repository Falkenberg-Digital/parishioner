<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The room and equipment approvals of the bookings of the current tenant (FR-BKG-018 to FR-BKG-023,
 * ADR-0056). A method that names a booking that does not exist throws InvalidArgumentException.
 */
interface Approvals
{
    public const int REMARK_LENGTH = 1000;

    /**
     * Approves the group of the booking, or withholds approval, in the name of the account with an
     * optional remark; null when it was recorded.
     */
    public function decide(int $booking, ApprovalGroup $group, bool $approve, ?string $remark, int $account): ?ApprovalRefusal;

    /** Whether the account may decide on the group of the booking (ADR-0056 item 1). */
    public function mayDecide(Booking $booking, ApprovalGroup $group, int $account): bool;

    /** @return list<ApprovalRecord> the history of the booking, oldest first */
    public function history(int $booking): array;

    /** @return list<ApprovalQueueEntry> the bookings waiting for a decision of the account, by start */
    public function queue(int $account): array;

    /** Whether the account may decide on some group of some booking, for the interface to offer the queue. */
    public function mayApprove(int $account): bool;
}
