<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The two lists the absences are set up with (FR-ADM-022, FR-ADM-023, ADR-0093 item 1). */
enum SetupKind: string
{
    case StaffGroup = 'staff_group';
    case AbsenceType = 'absence_type';
}
