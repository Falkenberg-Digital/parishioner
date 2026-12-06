<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The two catalogs of a tenant that bookings use (FR-ADM-021, ADR-0049). */
enum CatalogKind: string
{
    case Role = 'role';
    case Service = 'service';
}
