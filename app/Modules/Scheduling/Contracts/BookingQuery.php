<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * A question about the bookings (ADR-0077 item 7): the kinds, the condition a booking must meet, and
 * the order. The order always ends with the start and then the identifier, so that equal values keep
 * one order across pages (NFR-PERF-013).
 */
final readonly class BookingQuery
{
    /**
     * @param  list<BookingKind>  $kinds  no kind finds nothing
     * @param  list<BookingOrder>  $order
     */
    public function __construct(public array $kinds, public BookingCondition $condition, public array $order = []) {}
}
