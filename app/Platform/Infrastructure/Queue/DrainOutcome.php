<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

/** What a drain did: whether it held the lock, and how many jobs it took. */
final readonly class DrainOutcome
{
    public function __construct(public bool $ran, public int $jobs) {}
}
