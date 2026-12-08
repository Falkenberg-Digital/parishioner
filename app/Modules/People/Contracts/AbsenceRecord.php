<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * A stored absence as a reader who may read it sees it (FR-ABS-024, FR-ABS-030): the person, the
 * group, the type and its label, the ranges in order, who recorded and last changed it and when.
 */
final readonly class AbsenceRecord
{
    /** @param list<array{0: string, 1: string}> $ranges */
    public function __construct(
        public int $id,
        public int $person,
        public string $name,
        public int $group,
        public int $type,
        public string $typeLabel,
        public array $ranges,
        public ?int $recordedBy,
        public string $recordedAt,
        public ?int $changedBy,
        public string $changedAt,
    ) {}
}
