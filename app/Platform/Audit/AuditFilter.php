<?php

declare(strict_types=1);

namespace App\Platform\Audit;

use DateTimeImmutable;

/** What a reader of the trail narrows it to (FR-ADM-034): an actor, an action, a time span. */
final readonly class AuditFilter
{
    public function __construct(
        public ?int $actorAccount = null,
        public ?string $action = null,
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $until = null,
    ) {}
}
