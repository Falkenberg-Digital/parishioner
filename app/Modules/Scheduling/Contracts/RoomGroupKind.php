<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** A standard group of rooms, or the tenant's one equipment group (ADR-0047 item 5, ADR-0048 item 4). */
#[CatalogEnumeration('Room group kind')]
enum RoomGroupKind: string
{
    case Standard = 'standard';
    case Equipment = 'equipment';
}
