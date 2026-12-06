<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The status of a rental (FR-BKG-029, ADR-0050 item 3); the tenant's catalog ships them and `cancelled` (ADR-0057 item 4). */
#[CatalogEnumeration('Rental status')]
enum RentalStatus: string
{
    case Requested = 'requested';
    case Confirmed = 'confirmed';
    case ReleasedForInvoicing = 'released_for_invoicing';
}
