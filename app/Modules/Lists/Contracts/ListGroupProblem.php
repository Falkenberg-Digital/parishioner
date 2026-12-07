<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** Why a change to a list group is refused (ADR-0076 item 10). */
enum ListGroupProblem: string
{
    case InvalidName = 'invalid_name';
    case NameTaken = 'name_taken';
    /** The group for lists without a group cannot be deactivated. */
    case Needed = 'needed';

    /** The translation key of the refusal. */
    public function message(): string
    {
        return 'list_groups.problem.'.$this->value;
    }
}
