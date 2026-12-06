<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** A named group of the tenant's parishes, offered by selectors as a shortcut (ADR-0039 items 2 and 3). */
final readonly class RegionSummary
{
    public function __construct(public int $id, public string $name, public bool $active) {}
}
