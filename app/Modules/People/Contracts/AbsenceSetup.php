<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The staff groups with their members and keepers, and the absence types, of the current tenant
 * (FR-ABS-003 to FR-ABS-007, FR-ADM-022, FR-ADM-023, ADR-0093 items 1 to 3 and 5). The first read
 * places the shipped entries. Every change is audited; a method that names an entry that does not
 * exist throws InvalidArgumentException.
 */
interface AbsenceSetup
{
    public const int NAME_LENGTH = 100;

    /** @return list<SetupEntry> in display order */
    public function entries(SetupKind $kind): array;

    public function add(SetupKind $kind, string $name, int $actor): int|SetupProblem;

    public function rename(SetupKind $kind, int $id, string $name, int $actor): ?SetupProblem;

    public function setActive(SetupKind $kind, int $id, bool $active, int $actor): void;

    /** Moves an entry one place earlier (-1) or later (1). */
    public function move(SetupKind $kind, int $id, int $step, int $actor): void;

    /** Removes an entry that no absence names (FR-ABS-004, FR-ABS-005). */
    public function remove(SetupKind $kind, int $id, int $actor): ?SetupProblem;

    /** @return list<int> the persons of a staff group */
    public function members(int $group): array;

    /** @param list<int> $persons */
    public function setMembers(int $group, array $persons, int $actor): void;

    /** @param list<int> $accounts */
    public function setKeepers(int $group, array $accounts, int $actor): void;
}
