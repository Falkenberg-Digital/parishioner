<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

/**
 * One week of the trends (ADR-0108): the day it starts on, the bookings that start in it by kind,
 * and the bookings of the same week a year earlier.
 */
final readonly class BookingWeek
{
    /**
     * @param  string  $first  the local day the week starts on, YYYY-MM-DD
     * @param  array<string, int>  $bookings  the bookings that start in the week, by the value of their kind
     * @param  ?int  $lastYear  the bookings of the same week a year earlier; null when the year before held none
     */
    public function __construct(
        public string $first,
        public array $bookings,
        public ?int $lastYear,
    ) {}
}
