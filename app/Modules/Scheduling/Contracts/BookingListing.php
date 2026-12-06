<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * The criteria of the booking list of phase P2 and the kinds each applies to (FR-BKG-032,
 * ADR-0064). A filter names values per criterion; criteria are combined with "and".
 */
interface BookingListing
{
    /** @return list<string> the criteria, in the order they are offered */
    public function criteria(): array;

    /** @return list<string> the booking kinds a criterion applies to */
    public function appliesTo(string $criterion): array;

    /**
     * The filter without unknown criteria and without criteria that name no value.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, list<string>>
     */
    public function filter(array $input): array;

    /**
     * The first criterion in use that applies to none of the kinds the filter asks for, or null.
     *
     * @param  array<string, list<string>>  $filter
     */
    public function refused(array $filter): ?string;

    /**
     * Whether a booking is in the filtered list; `position` is its place in a series (`none`,
     * `member` or `first`).
     *
     * @param  array<string, list<string>>  $filter
     */
    public function matches(array $filter, Booking $booking, string $position): bool;
}
