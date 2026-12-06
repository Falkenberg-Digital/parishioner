<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Availability of rooms and equipment for a booking, saved or not (FR-BKG-012, FR-BKG-013,
 * ADR-0055 item 4). Reads without locks and writes nothing; the same for every asker. The contract
 * packages B and D read.
 */
interface Availability
{
    /**
     * Every obstacle for the resources of the query, by resource in the order asked. A resource
     * without one is free. A cancelled event meets none.
     *
     * @return list<Obstacle>
     */
    public function obstacles(AvailabilityQuery $query): array;

    /**
     * Every obstacle of a saved booking as it stands now, itself left out (FR-BKG-033). A cancelled
     * event or rental meets none.
     *
     * @return list<Obstacle>
     */
    public function of(Booking $booking): array;
}
