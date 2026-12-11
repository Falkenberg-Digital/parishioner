<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Contracts;

use App\Modules\Lists\Contracts\SavedList;

/**
 * The key figures of the moment for one account (ADR-0108): what waits for them, what comes, what
 * they saved, what is published and who is there. A null figure is one the account may not see.
 */
final readonly class DashboardFigures
{
    /**
     * @param  list<UpcomingFigure>  $upcoming
     * @param  ?SavedList  $ownList  the built-in list of the account's own bookings
     * @param  ?int  $ownBookings  the bookings in it; null without the list
     */
    public function __construct(
        public int $notices,
        public ?int $approvals,
        public BookingFigure $today,
        public array $upcoming,
        public ?SavedList $ownList,
        public ?int $ownBookings,
        public int $lists,
        public ?int $postsVisible,
        public ?int $postsDrafts,
        public int $people,
        public ?int $absent,
    ) {}
}
