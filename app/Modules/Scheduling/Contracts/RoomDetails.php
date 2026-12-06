<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** What an administrator enters for a room (ADR-0047 items 3 and 4). */
final readonly class RoomDetails
{
    public function __construct(
        public int $buildingId,
        public int $groupId,
        public string $shortCode,
        public string $name,
        public int $bufferDaysBefore = 0,
        public int $bufferDaysAfter = 0,
        public ?string $colour = null,
        public bool $approvalRequired = false,
    ) {}
}
