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
     * `member` or `first`), `conflicts` its conflict states as `BookingConflicts::states()` gives them.
     *
     * @param  array<string, list<string>>  $filter
     * @param  array{rooms?: list<string>, equipment?: list<string>}  $conflicts
     */
    public function matches(array $filter, Booking $booking, string $position, array $conflicts = []): bool;

    /** @return list<string> the colour rules of the list (FR-SER-016, ADR-0070 item 1) */
    public function colourRules(): array;

    /**
     * The mark of each booking a colour rule marks, by booking: one of the chart colours 1 to 5, what
     * it stands for (`single`, `first` or `series`) and, for a series, its number in the list
     * (ADR-0070 items 2 and 3).
     *
     * @param  list<Booking>  $bookings  in the order of the list
     * @param  array<int, string>  $positions  the series position of the occurrences
     * @return array<int, array{colour: int, stands: string, number: ?int}>
     */
    public function marks(string $rule, array $bookings, array $positions): array;
}
