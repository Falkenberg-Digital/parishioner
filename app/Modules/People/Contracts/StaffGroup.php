<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** A staff group as the absence layer of the calendar offers it (FR-CAL-046). */
final readonly class StaffGroup
{
    public function __construct(public int $id, public string $name) {}
}
