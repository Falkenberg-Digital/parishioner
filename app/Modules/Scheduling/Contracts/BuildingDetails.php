<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** What an administrator enters for a building; the parish is chosen once (ADR-0047 item 2). */
final readonly class BuildingDetails
{
    public function __construct(public int $parishId, public string $name, public string $site, public ?string $colour = null) {}
}
