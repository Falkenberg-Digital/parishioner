<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

use DateTimeImmutable;

/** Who created a person record and when, and who changed it last and when (FR-DIR-024, FR-DIR-036). */
final readonly class PersonHistory
{
    public function __construct(
        public ?int $createdBy,
        public DateTimeImmutable $createdAt,
        public ?int $changedBy,
        public DateTimeImmutable $changedAt,
    ) {}
}
