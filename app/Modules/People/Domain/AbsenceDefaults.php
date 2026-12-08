<?php

declare(strict_types=1);

namespace App\Modules\People\Domain;

/**
 * The staff groups and absence types every tenant starts with, by their shipped keys, in their
 * order (FR-ABS-003, FR-ABS-006, ADR-0093 item 1).
 */
final class AbsenceDefaults
{
    public const array STAFF_GROUPS = ['clergy', 'parish_council', 'sacristans', 'music', 'office', 'catechists', 'readers', 'altar_servers', 'team'];

    public const array ABSENCE_TYPES = ['leave', 'illness_or_accident', 'compensation', 'camp', 'free_time', 'further_training', 'military_or_civil_defence'];
}
