<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** A building of the tenant in one parish (FR-BKG-001, ADR-0047 item 2). */
final readonly class BuildingSummary
{
    public function __construct(
        public int $id,
        public int $parishId,
        public string $name,
        public string $site,
        public ?string $colour,
        public bool $active,
    ) {}
}
