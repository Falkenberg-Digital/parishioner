<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use InvalidArgumentException;

/**
 * One level of the order of a booking query (ADR-0077 item 11, ADR-0080 items 3 and 4): a fact and
 * the direction. A fact with one value per booking is ordered by that value, or, with a ranking, by
 * the position of the value in it; a fact with several values per booking needs a ranking and is
 * ordered by the first of its values in that order. A booking without a value, or with one the
 * ranking does not hold, comes last in both directions.
 */
final readonly class BookingOrder
{
    /**
     * @param  ?list<int|string>  $ranking  the values in the order they sort in, such as records by their names
     *
     * @throws InvalidArgumentException for the series position, the weekday and the conflicts, and for a set without a ranking
     */
    public function __construct(public BookingFact $fact, public bool $descending = false, public ?array $ranking = null)
    {
        $derived = in_array($fact, [BookingFact::SeriesPosition, BookingFact::Weekday, BookingFact::RoomConflicts, BookingFact::EquipmentConflicts], true);
        if ($derived || ($fact->shape() === FactShape::Set && $ranking === null)) {
            throw new InvalidArgumentException("Bookings cannot be ordered by {$fact->value}.");
        }
    }
}
