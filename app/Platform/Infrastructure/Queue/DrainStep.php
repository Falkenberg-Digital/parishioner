<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

/** Work the drain does before it takes jobs (ADR-0036 item 2). */
interface DrainStep
{
    public function run(): void;
}
