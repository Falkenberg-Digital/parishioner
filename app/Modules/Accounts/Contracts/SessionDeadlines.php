<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** When a signed-in session ends, by idleness and by its lifetime, in Unix seconds (NFR-A11Y-014, ADR-0033 item 4). */
final readonly class SessionDeadlines
{
    public function __construct(public int $idleEndsAt, public int $lifetimeEndsAt) {}
}
