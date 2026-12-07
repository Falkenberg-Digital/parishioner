<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Answers a booking query in the database (ADR-0077 item 7), each call with one statement on the
 * bookings. A deleted booking is never counted or returned.
 */
interface BookingSearch
{
    public function count(BookingQuery $query): int;

    /**
     * The identifiers of one page of the bookings that meet the query, in its order.
     *
     * @return list<int>
     */
    public function page(BookingQuery $query, int $offset, int $limit): array;

    /**
     * The bookings that meet the query, counted by the values of facts (ADR-0080 item 10): for
     * each value the bookings that have it in one of the facts, and the distinct days of the
     * tenant's calendar those bookings occupy. A booking with several values counts for each of
     * them, a booking without one for the value null. An instant is counted by its local day,
     * `Y-m-d`; a text without regard to case. An organizer who is an internal contact only is no
     * value, because the tally is shown to every reader.
     *
     * @param  list<BookingFact>  $facts  at least one
     * @param  ?int  $qualifier  for the role holders: the role they hold
     * @param  array<string, string>  $merged  stored values that count as one value, each with the value it counts as; a booking with several of them counts once for it
     * @return list<BookingTally> highest number of bookings first
     */
    public function tally(BookingQuery $query, array $facts, ?int $qualifier = null, array $merged = []): array;

    /**
     * The values of facts for some bookings, as the tally reads them, each value once.
     *
     * @param  list<int>  $bookings
     * @param  list<BookingFact>  $facts  at least one
     * @return array<int, list<int|string>> by booking; a booking without a value is not named
     */
    public function values(array $bookings, array $facts, ?int $qualifier = null): array;
}
