<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** A bookable room with its code, group and buffer rule (FR-BKG-002, FR-BKG-010, ADR-0047 items 3 and 4). */
final readonly class RoomSummary
{
    public function __construct(
        public int $id,
        public int $buildingId,
        public int $groupId,
        public string $shortCode,
        public string $name,
        public int $bufferDaysBefore,
        public int $bufferDaysAfter,
        public ?string $colour,
        public bool $approvalRequired,
        public bool $active,
    ) {}
}
