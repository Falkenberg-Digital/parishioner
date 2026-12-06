<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** Who a document of a booking is for (FR-EVT-022, ADR-0053 item 1). */
#[CatalogEnumeration('Document audience')]
enum DocumentAudience: string
{
    case Internal = 'internal';
    case External = 'external';
}
