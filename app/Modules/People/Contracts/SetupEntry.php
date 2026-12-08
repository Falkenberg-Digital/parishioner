<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * A staff group or an absence type: its entered name or, until it is renamed, its shipped key, and
 * how many members (a staff group) and absences name it (ADR-0093 items 1 and 5).
 */
final readonly class SetupEntry
{
    /** @param list<int> $keepers the accounts that keep the absences of a staff group */
    public function __construct(
        public int $id,
        public SetupKind $kind,
        public ?string $name,
        public ?string $shipped,
        public bool $active,
        public int $members,
        public int $absences,
        public array $keepers = [],
    ) {}
}
