<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The status of an event (FR-EVT-008, ADR-0051 item 5). */
#[CatalogEnumeration('Event status')]
enum EventStatus: string
{
    case Planned = 'planned';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
}
