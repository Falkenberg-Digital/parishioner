<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The catalogs of a tenant that bookings use (FR-ADM-021, FR-BKG-026, FR-BKG-029, FR-EVT-020, FR-EVT-021, ADR-0049, ADR-0057, ADR-0063, ADR-0098). */
enum CatalogKind: string
{
    case Role = 'role';
    case Service = 'service';
    case BlockReason = 'block_reason';
    case RentalStatus = 'rental_status';
    case PublicationArea = 'publication_area';
    case PrintChannel = 'print_channel';
    case AdvertisingChannel = 'advertising_channel';
}
