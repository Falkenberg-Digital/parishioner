<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** Why a staff group or an absence type was refused (ADR-0093 items 1 and 5). */
enum SetupProblem: string
{
    case InvalidName = 'invalid_name';
    case NameTaken = 'name_taken';
    case InUse = 'in_use';

    /** The translation key of the message. */
    public function message(): string
    {
        return 'staff_groups.problem.'.$this->value;
    }
}
