<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The lists the system writes for every tenant (FR-LST-028 to FR-LST-030, ADR-0079 item 5). The
 * list of a parish exists once per parish.
 */
enum BuiltInList: string
{
    case EverythingCurrent = 'everything_current';
    case CurrentEvents = 'current_events';
    case CurrentRentals = 'current_rentals';
    case CurrentBlockedPeriods = 'current_blocked_periods';
    case MyBookings = 'my_bookings';
    case Parish = 'parish';
}
