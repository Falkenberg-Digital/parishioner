<?php

declare(strict_types=1);

namespace App\Platform\Search;

/** Who searches (ADR-0082 item 5): an account, the person it belongs to, and whether it administers the tenant. */
final readonly class SearchReader
{
    public function __construct(public int $account, public int $person, public bool $administers) {}
}
