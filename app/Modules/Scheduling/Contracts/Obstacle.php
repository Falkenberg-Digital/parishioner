<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * One reason a room or piece of equipment is not simply free for a booking (FR-BKG-012 criterion 1):
 * the other booking, and the coupling when one is the cause.
 */
final readonly class Obstacle
{
    public function __construct(
        public ObstacleType $type,
        public ResourceKind $kind,
        public int $resource,
        public int $booking,
        public ?int $coupling = null,
    ) {}

    /** Names the obstacle in a confirmation, so that a new warning is never confirmed unseen (ADR-0055 item 5). */
    public function key(): string
    {
        return "{$this->type->value}:{$this->kind->value}:{$this->resource}:{$this->booking}";
    }
}
