<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

/**
 * The use of one room in the month (ADR-0108): the bookings of this month and of the month before.
 */
final readonly class RoomUse
{
    public function __construct(
        public int $room,
        public int $thisMonth,
        public int $lastMonth,
    ) {}
}
