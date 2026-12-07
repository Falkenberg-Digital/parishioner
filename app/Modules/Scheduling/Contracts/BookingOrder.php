<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use InvalidArgumentException;

/** One level of the order of a booking query: a fact with one value per booking, and the direction. */
final readonly class BookingOrder
{
    /** @throws InvalidArgumentException for a set, the series position or the weekday */
    public function __construct(public BookingFact $fact, public bool $descending = false)
    {
        if ($fact->shape() === FactShape::Set || $fact === BookingFact::SeriesPosition || $fact === BookingFact::Weekday) {
            throw new InvalidArgumentException("Bookings cannot be ordered by {$fact->value}.");
        }
    }
}
