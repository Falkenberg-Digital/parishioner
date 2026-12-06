<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The layer of public output a publication area belongs to (ADR-0063 item 1). */
enum AreaLayer: string
{
    case Website = 'website';
    case Newsletter = 'newsletter';
}
