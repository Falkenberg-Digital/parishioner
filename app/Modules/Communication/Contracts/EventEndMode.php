<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** How the publication of an event post ends (FR-PUB-037, ADR-0099 item 13). */
#[CatalogEnumeration('Event post end mode')]
enum EventEndMode: string
{
    case BookingStart = 'booking_start';
    case RegistrationDeadline = 'registration_deadline';
    case Fixed = 'fixed';
}
