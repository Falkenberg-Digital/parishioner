<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * What stands between a booking and a resource (ADR-0054, ADR-0055): a booking that holds it, a
 * booking that holds a coupled room, a soft conflict with a planned event, or a tight turnaround.
 */
enum ObstacleType: string
{
    case Taken = 'taken';
    case Coupled = 'coupled';
    case Soft = 'soft';
    case Tight = 'tight';

    /** A warning may be saved after a confirmation; the other types refuse the save (FR-EVT-031). */
    public function isWarning(): bool
    {
        return $this === self::Soft || $this === self::Tight;
    }
}
