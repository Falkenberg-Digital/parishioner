<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** How the publication of an event post starts (FR-PUB-036, ADR-0099 item 13). */
#[CatalogEnumeration('Event post start mode')]
enum EventStartMode: string
{
    case Immediate = 'immediate';
    case Fixed = 'fixed';
    case RelativeToBooking = 'relative_to_booking';
}
