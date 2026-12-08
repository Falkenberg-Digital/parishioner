<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The state of delivering a change notice by the digest (FR-NTF-018, ADR-0096 item 9). */
#[CatalogEnumeration('Delivery state')]
enum DeliveryState: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Suppressed = 'suppressed';
}
