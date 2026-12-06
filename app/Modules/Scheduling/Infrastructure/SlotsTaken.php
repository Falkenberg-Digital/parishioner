<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\BookingProblem;
use App\Modules\Scheduling\Contracts\BookingProblems;
use App\Modules\Scheduling\Contracts\HardConflict;
use App\Modules\Scheduling\Contracts\ResourceKind;
use RuntimeException;

/** Rolls a save back when the guard refuses it, carrying its hard conflicts out (ADR-0054 item 2). */
final class SlotsTaken extends RuntimeException
{
    /** @param non-empty-list<HardConflict> $conflicts */
    public function __construct(public readonly array $conflicts)
    {
        parent::__construct('A resource of the booking is taken.');
    }

    /** The refusal: the field of each kind of resource taken, and every conflict. */
    public function problems(): BookingProblems
    {
        $fields = [];
        foreach ($this->conflicts as $conflict) {
            $fields[$conflict->kind === ResourceKind::Room ? 'rooms' : 'equipment'] = BookingProblem::Conflict;
        }

        return new BookingProblems($fields, $this->conflicts);
    }
}
