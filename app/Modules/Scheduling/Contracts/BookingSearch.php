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
}
