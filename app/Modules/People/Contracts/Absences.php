<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * The staff groups and the absences of their members, as the calendar reads them (FR-CAL-018,
 * FR-CAL-038, FR-CAL-046, FR-CAL-060, ADR-0085 item 15), limited to what the reading account may
 * read (FR-ABS-024, ADR-0093 item 7).
 */
interface Absences
{
    /** @return list<StaffGroup> the active groups the account may read, in their order */
    public function groups(int $account): array;

    /** @return list<int> the groups a person is a member of */
    public function groupsOf(int $person): array;

    /**
     * The absences the account may read of the members of the groups that touch the days from the
     * first to the last, once in the row of each of these groups they are recorded in, by group,
     * then first day, then name. An absence of several ranges gives one entry per range.
     *
     * @param  list<int>  $groups
     * @return list<AbsenceEntry>
     */
    public function during(array $groups, string $first, string $last, int $account): array;
}
