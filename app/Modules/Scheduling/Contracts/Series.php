<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Recurring series of events (FR-SER-006 to FR-SER-022, ADR-0058): a rule of a day interval and a
 * last date, an edited date list, generation through the booking guard, and changes to one or to
 * all future occurrences.
 */
interface Series
{
    /**
     * The dates the rule yields from the source's local date (FR-SER-008); writes nothing.
     *
     * @return list<string>|SeriesProblem
     */
    public function calculate(int $booking, int $interval, string $last): array|SeriesProblem;

    /**
     * Creates the series and one occurrence per date of the list (FR-SER-011 to FR-SER-013); the dates
     * of the rule missing from the list are kept as removed by the user.
     *
     * @param  list<string>  $dates
     */
    public function create(int $booking, int $interval, string $last, array $dates, int $account): int|SeriesProblem;

    /**
     * Adds dates to a series and generates them (FR-SER-019, ADR-0058 item 8).
     *
     * @param  list<string>  $dates
     */
    public function extend(int $series, array $dates, int $account): ?SeriesProblem;

    public function find(int $series): ?SeriesRecord;

    /**
     * The limits of a rule: the longest interval in days and the most dates (ADR-0058).
     *
     * @return array{interval: int, dates: int}
     */
    public function limits(): array;

    /** Whether the account may start a series from the booking or add dates to its series. */
    public function mayGenerate(Booking $booking, int $account): bool;

    /** Takes an occurrence out of its series (FR-SER-014 criterion 3); false when the account may not edit it. */
    public function detach(int $booking, int $account): bool;

    /**
     * Saves the draft on every occurrence of the booking's series that starts after now, each keeping
     * its date and taking the draft's times of day (ADR-0058 item 10).
     *
     * @return list<SeriesChange>
     */
    public function applyToFuture(int $booking, BookingDraft $draft, int $account): array;

    /**
     * The occurrences of a series that start after now, by start (FR-SER-020 criterion 1).
     *
     * @return list<Booking>
     */
    public function future(int $series): array;

    /**
     * Cancels every future occurrence of the series (FR-SER-020).
     *
     * @return list<SeriesChange>
     */
    public function cancelFuture(int $series, int $account): array;
}
