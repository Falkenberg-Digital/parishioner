<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** A room group, or the equipment group, which has no name of its own (FR-BKG-003, ADR-0047 item 5). */
final readonly class RoomGroupSummary
{
    public function __construct(public int $id, public ?string $name, public RoomGroupKind $kind, public bool $active) {}
}
