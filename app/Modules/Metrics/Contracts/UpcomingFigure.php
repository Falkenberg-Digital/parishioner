<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

/**
 * The bookings of every kind that start in the coming days (ADR-0108): the figure of those that
 * start and the change against the days of the same length before them.
 */
final readonly class UpcomingFigure
{
    /**
     * @param  int  $days  the days the figure covers
     * @param  int  $change  the count of the coming days less the count of the days before them
     */
    public function __construct(
        public int $days,
        public BookingFigure $starting,
        public int $change,
    ) {}
}
