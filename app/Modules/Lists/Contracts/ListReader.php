<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * Who reads or changes the saved lists (ADR-0079 items 2 and 3): an account, the person it belongs
 * to, and whether it administers the tenant.
 */
final readonly class ListReader
{
    public function __construct(public int $account, public int $person, public bool $administers) {}
}
