<?php

declare(strict_types=1);

namespace App\Platform\Audit;

/** One page of a search of the trail. */
final readonly class AuditPage
{
    /** @param list<AuditRecord> $records */
    public function __construct(public array $records, public int $total) {}
}
