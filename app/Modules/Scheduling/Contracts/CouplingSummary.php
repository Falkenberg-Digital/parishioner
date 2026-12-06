<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The blocked room is unavailable while the blocking room is occupied (FR-BKG-007, ADR-0048 item 3). */
final readonly class CouplingSummary
{
    public function __construct(public int $id, public int $blockingRoomId, public int $blockedRoomId, public ?string $reason) {}
}
