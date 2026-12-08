<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** An absence as it is entered (FR-ABS-001, ADR-0093 item 4): ranges of local days, YYYY-MM-DD. */
final readonly class AbsenceDraft
{
    /** @param list<array{0: string, 1: string}> $ranges */
    public function __construct(public int $person, public int $group, public int $type, public array $ranges) {}
}
