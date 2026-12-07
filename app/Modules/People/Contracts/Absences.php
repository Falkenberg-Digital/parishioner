<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The staff groups and the absences of their members, as the calendar reads them (FR-CAL-018,
 * FR-CAL-038, FR-CAL-046, FR-CAL-060, ADR-0085 item 15). Package C builds them in phase P4; until
 * then the tenant has no staff group.
 */
interface Absences
{
    /** @return list<StaffGroup> the active groups, in their order */
    public function groups(): array;

    /** @return list<int> the groups a person is a member of */
    public function groupsOf(int $person): array;

    /**
     * The absences of the members of the groups that touch the days from the first to the last,
     * once in the row of each of these groups a person is a member of, by group, then first day,
     * then name.
     *
     * @param  list<int>  $groups
     * @return list<AbsenceEntry>
     */
    public function during(array $groups, string $first, string $last): array;
}
