<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/**
 * One absence of one member of a staff group over a run of local days, as the calendar shows it in
 * the row of that group (FR-CAL-038, FR-CAL-060): the person, the type and the first and last day.
 */
final readonly class AbsenceEntry
{
    public function __construct(
        public int $absence,
        public int $group,
        public int $person,
        public string $name,
        public string $type,
        public string $first,
        public string $last,
    ) {}
}
