<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * What an account may read and keep of the absences (FR-ABS-019, FR-ABS-024, ADR-0093 item 3): the
 * staff groups it keeps, its person, and the groups that person belongs to, in which it reads and
 * keeps that person's own absences only.
 */
final readonly class AbsenceReach
{
    /**
     * @param  list<int>  $kept
     * @param  list<int>  $own
     */
    public function __construct(public array $kept, public ?int $person, public array $own) {}

    /** Whether the account reads anything of the group. */
    public function reads(int $group): bool
    {
        return in_array($group, $this->kept, true) || in_array($group, $this->own, true);
    }

    /** Whether the account may record, change and withdraw the absences of the person in the group. */
    public function keeps(int $group, int $person): bool
    {
        return in_array($group, $this->kept, true) || ($person === $this->person && in_array($group, $this->own, true));
    }
}
