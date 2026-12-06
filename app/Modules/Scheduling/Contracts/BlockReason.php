<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** Why a resource is blocked, from the shipped defaults (FR-BKG-026, ADR-0050 item 3, ADR-0057 item 3). */
#[CatalogEnumeration('Blocked period reason defaults')]
enum BlockReason: string
{
    case Renovation = 'renovation';
    case Cleaning = 'cleaning';
    case Repair = 'repair';
    case Other = 'other';
}
