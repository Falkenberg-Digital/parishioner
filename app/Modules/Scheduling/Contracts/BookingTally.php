<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * One line of a tally of bookings by a fact (ADR-0080 item 10): a value, the number of bookings
 * that have it, and the number of distinct local days those bookings occupy.
 */
final readonly class BookingTally
{
    /** @param  int|string|null  $value  the value; null for the bookings without one */
    public function __construct(public int|string|null $value, public int $bookings, public int $days) {}
}
