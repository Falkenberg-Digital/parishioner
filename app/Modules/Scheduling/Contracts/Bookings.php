<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The bookings of the current tenant (FR-EVT-001, ADR-0050, ADR-0051). Every write is made in the
 * name of an account, which must be allowed to make it; a method that names a booking that does not
 * exist throws InvalidArgumentException.
 */
interface Bookings
{
    public const int TITLE_LENGTH = 200;

    public const int SHORT_TITLE_LENGTH = 60;

    public const int TOPIC_LENGTH = 100;

    public const int DESCRIPTION_LENGTH = 20000;

    public const int REMARKS_LENGTH = 5000;

    public const int PARTY_NAME_LENGTH = 200;

    public const int PARTY_CONTACT_LENGTH = 500;

    public const int BLOCK_NOTE_LENGTH = 500;

    public const int ROLE_NOTE_LENGTH = 500;

    public const int SERVICE_NOTE_LENGTH = 2000;

    /** @return list<Booking> every booking that is not deleted, by start, then by id */
    public function all(): array;

    /**
     * The bookings that are not deleted among the given ones, in the given order, with one read.
     *
     * @param  list<int>  $ids
     * @return list<Booking>
     */
    public function some(array $ids): array;

    /** The booking, deleted or not; null when there is none. */
    public function find(int $id): ?Booking;

    /** Creates the booking; a blocked period with several targets becomes one per target, and the first is answered (ADR-0057 item 2). */
    public function create(BookingDraft $draft, int $account): int|BookingProblems;

    /** Saves a booking of the same kind; the draft's kind is ignored. */
    public function update(int $id, BookingDraft $draft, int $account): ?BookingProblems;

    /** Deletes a booking entered in error, if the account may (FR-EVT-027); false when it may not. */
    public function delete(int $id, int $account): bool;

    public function access(Booking $booking, int $account): BookingAccess;

    /** Whether the account may create a booking of some kind. */
    public function mayCreate(int $account): bool;

    /**
     * The kinds the account may create: events and rentals with the creation of bookings in some
     * parish, blocked periods with the maintenance of resources (ADR-0057 item 1).
     *
     * @return list<BookingKind>
     */
    public function creatableKinds(int $account): array;
}
