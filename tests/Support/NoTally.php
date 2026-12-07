<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Scheduling\Contracts\BookingQuery;

/** For a stand-in of the booking search that is asked for counts and pages only. */
trait NoTally
{
    public function tally(BookingQuery $query, array $facts, ?int $qualifier = null, array $merged = []): array
    {
        return [];
    }

    public function values(array $bookings, array $facts, ?int $qualifier = null): array
    {
        return [];
    }
}
