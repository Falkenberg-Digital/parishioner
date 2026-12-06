<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** What a booking is; fixed when it is created (FR-EVT-002, ADR-0050 item 3). */
#[CatalogEnumeration('Booking kind')]
enum BookingKind: string
{
    case Event = 'event';
    case Rental = 'rental';
    case BlockedPeriod = 'blocked_period';
}
