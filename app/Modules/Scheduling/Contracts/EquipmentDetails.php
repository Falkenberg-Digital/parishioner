<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** What an administrator enters for a piece of equipment (ADR-0047 item 6). */
final readonly class EquipmentDetails
{
    public function __construct(public string $name, public ?int $roomId = null, public ?string $colour = null, public bool $approvalRequired = false) {}
}
