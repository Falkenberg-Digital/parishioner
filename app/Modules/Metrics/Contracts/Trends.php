<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

/**
 * The trends of the bookings of the tenant (ADR-0108): the weeks around the current one, the days
 * of the week before it and the rooms of the month.
 */
final readonly class Trends
{
    /**
     * @param  list<BookingWeek>  $weeks  the weeks around the current one
     * @param  array<int, int>  $weekdays  the bookings of each day of the week, by its number (1 = Monday to 7 = Sunday)
     * @param  list<RoomUse>  $rooms  the rooms of the month, the most used first
     */
    public function __construct(
        public array $weeks,
        public array $weekdays,
        public array $rooms,
    ) {}
}
