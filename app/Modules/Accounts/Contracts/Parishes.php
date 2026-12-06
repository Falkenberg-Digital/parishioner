<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** The parishes of the current tenant (ADR-0034 item 2). */
interface Parishes
{
    /** @return list<ParishSummary> in display order, then by name */
    public function all(): array;

    /** Adds a parish and returns its identifier. */
    public function add(string $name, string $shortCode): int;
}
