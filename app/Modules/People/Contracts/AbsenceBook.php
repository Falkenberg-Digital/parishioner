<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The absences of the current tenant (FR-ABS-001, FR-ABS-008, FR-ABS-019 to FR-ABS-024,
 * FR-ABS-030, ADR-0093 items 3, 4 and 8). Every method takes the acting account and answers only
 * what it may read; recording, changing and withdrawing are refused with `NotAllowed` for an account
 * that may not keep the absence. A method that names an absence the account may not read throws
 * InvalidArgumentException.
 */
interface AbsenceBook
{
    /** The most ranges one absence holds (FR-ABS-001, ADR-0093 item 4). */
    public const int RANGES = 20;

    public function reach(int $account): AbsenceReach;

    public function record(AbsenceDraft $draft, int $account): int|AbsenceRefusal;

    public function change(int $absence, AbsenceDraft $draft, int $account): ?AbsenceRefusal;

    /** False when the account may not keep the absence. */
    public function withdraw(int $absence, int $account): bool;

    public function find(int $absence, int $account): ?AbsenceRecord;

    /**
     * The absences the account may read in the groups that touch the days from the first to the
     * last, by group, then first day, then name.
     *
     * @param  list<int>  $groups
     * @return list<AbsenceRecord>
     */
    public function between(array $groups, string $first, string $last, int $account): array;

    /**
     * The members of each group the account may read, by family and given name; archived persons
     * only when asked (FR-ABS-011, FR-ABS-027), and only the account's own person in a group it
     * reads but does not keep.
     *
     * @param  list<int>  $groups
     * @return array<int, array<int, PersonName>> each group's members by person id
     */
    public function members(array $groups, bool $archived, int $account): array;
}
