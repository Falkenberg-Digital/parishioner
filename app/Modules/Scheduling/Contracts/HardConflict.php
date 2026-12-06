<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * Why a save was refused: a resource it names is taken by another booking (FR-BKG-014, ADR-0054).
 * When a room coupling blocks the room rather than the booking itself, `coupling` names it, and the
 * other booking occupies the other room of the coupling (FR-BKG-008 criterion 3).
 */
final readonly class HardConflict
{
    public function __construct(
        public ResourceKind $kind,
        public int $resource,
        public int $booking,
        public ?int $coupling = null,
    ) {}
}
