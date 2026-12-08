<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The message inbox of an account (FR-NTF-012 to FR-NTF-016, FR-NTF-020, ADR-0096 items 7 and 10).
 * Every method acts on the account's own notices only.
 */
interface Notices
{
    /** @return list<Notice> the notices of the inbox, newest first */
    public function inbox(int $account): array;

    /** The notices of the inbox not yet read (FR-NTF-013). */
    public function unread(int $account): int;

    /** The account's notice, or null; it is not marked read. */
    public function find(int $notice, int $account): ?Notice;

    /** Marks the account's notice read (FR-NTF-014); a read notice stays read. */
    public function markRead(int $notice, int $account): void;

    /** Deletes the account's notice for this account alone (FR-NTF-015). */
    public function delete(int $notice, int $account): bool;

    /** Deletes the account's notices of one booking (FR-NTF-016); the number deleted. */
    public function deleteBooking(int $booking, int $account): int;

    /** Writes the account's missing notices of the booking changes of the last days still held (FR-NTF-020); audited; the number written. */
    public function rebuild(int $account, int $days): int;
}
