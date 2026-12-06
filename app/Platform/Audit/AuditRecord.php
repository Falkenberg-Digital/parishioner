<?php

declare(strict_types=1);

namespace App\Platform\Audit;

use DateTimeImmutable;

/** One record of the trail (NFR-SEC-037 criterion 2). */
final readonly class AuditRecord
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function __construct(
        public int $id,
        public DateTimeImmutable $occurredAt,
        public string $action,
        public ?int $actorAccount,
        public ?string $actorLabel,
        public string $subjectType,
        public ?string $subjectId,
        public ?array $before,
        public ?array $after,
        public AuditChannel $channel,
        public ?string $address,
    ) {}
}
