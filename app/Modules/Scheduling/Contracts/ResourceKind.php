<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The parts of the catalog that are ordered, deactivated and reactivated (ADR-0047 items 9 and 10). */
enum ResourceKind: string
{
    case Building = 'building';
    case Group = 'group';
    case Room = 'room';
    case Equipment = 'equipment';
}
