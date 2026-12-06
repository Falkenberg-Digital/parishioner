<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** A piece of equipment, free-standing or attached to a room (FR-BKG-004, ADR-0047 item 6). */
final readonly class EquipmentSummary
{
    public function __construct(
        public int $id,
        public ?int $roomId,
        public string $name,
        public ?string $colour,
        public bool $approvalRequired,
        public bool $active,
    ) {}
}
