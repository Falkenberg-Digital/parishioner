<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/**
 * One conflict between two saved bookings, from its detection to its resolution (FR-BKG-035,
 * ADR-0069 item 1). `booking` is the one with the lower id; each booking has its resource, the same
 * one unless a room coupling is the cause. Instants are UTC. An open record has no resolution.
 */
final readonly class ConflictRecord
{
    public function __construct(
        public int $id,
        public ObstacleType $type,
        public ResourceKind $kind,
        public int $booking,
        public int $other,
        public int $resource,
        public int $otherResource,
        public DateTimeImmutable $from,
        public DateTimeImmutable $until,
        public DateTimeImmutable $detectedAt,
        public int $detectedBy,
        public ?DateTimeImmutable $resolvedAt = null,
        public ?int $resolvedBy = null,
        public ?int $resolvedThrough = null,
        public ?ConflictResolution $resolution = null,
    ) {}

    /** The other booking of the conflict, seen from one of the two. */
    public function against(int $booking): int
    {
        return $booking === $this->booking ? $this->other : $this->booking;
    }

    /** The resource of one of the two bookings. */
    public function resourceOf(int $booking): int
    {
        return $booking === $this->booking ? $this->resource : $this->otherResource;
    }
}
