<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** A parish of the tenant as selectors show it (ADR-0034 item 2). */
final readonly class ParishSummary
{
    public function __construct(public int $id, public string $name, public string $shortCode, public bool $active) {}
}
