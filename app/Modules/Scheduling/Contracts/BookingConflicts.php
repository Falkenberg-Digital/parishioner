<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The trace of the conflicts between saved bookings of the current tenant (FR-BKG-035, ADR-0069).
 * Scheduling writes it with every save; this contract reads it.
 */
interface BookingConflicts
{
    /** The range of the period in days; the same numbers as the rule of the domain. */
    public const int PERIOD_MIN = 1;

    public const int PERIOD_MAX = 3650;

    /**
     * The records of a booking, open ones first, then by detection, newest first.
     *
     * @return list<ConflictRecord>
     */
    public function of(int $booking): array;

    /**
     * The open records of any of these bookings, by id (FR-CAL-053): what the day-by-resource view
     * names beside its blocks.
     *
     * @param  list<int>  $bookings
     * @return list<ConflictRecord>
     */
    public function openOf(array $bookings): array;

    /**
     * The records with these ids, in their order; an unknown id is left out.
     *
     * @param  list<int>  $ids
     * @return list<ConflictRecord>
     */
    public function records(array $ids): array;

    /** The days a resolved conflict is found by the list criteria. */
    public function period(): int;

    /** Sets the period; false when it is outside the permitted range. */
    public function setPeriod(int $days): bool;
}
