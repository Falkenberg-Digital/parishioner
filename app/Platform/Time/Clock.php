<?php

declare(strict_types=1);

namespace App\Platform\Time;

use DateTimeImmutable;

/**
 * The only source of the current time for Domain and Application code (guardrail B3). Instants
 * are UTC; zones are applied at the edges.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
