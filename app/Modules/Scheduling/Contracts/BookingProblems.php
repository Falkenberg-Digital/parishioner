<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Every refusal of one save, by field (FR-EVT-029 criterion 2), and, for a hard conflict, the
 * resources and bookings it concerns (FR-BKG-014, ADR-0054), and the warnings a save must confirm
 * first (ADR-0055 item 5).
 */
final readonly class BookingProblems
{
    /**
     * @param  non-empty-array<string, BookingProblem>  $fields
     * @param  list<HardConflict>  $conflicts
     * @param  list<Obstacle>  $warnings  soft conflicts and tight turnarounds not yet confirmed (FR-EVT-031)
     */
    public function __construct(public array $fields, public array $conflicts = [], public array $warnings = []) {}
}
