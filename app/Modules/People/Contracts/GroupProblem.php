<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** Why a change of a person group or of the template is refused (FR-DIR-009, FR-ADM-024). */
enum GroupProblem: string
{
    case InvalidName = 'invalid_name';
    case UnknownParent = 'unknown_parent';
    case OwnAncestor = 'own_ancestor';
    case OtherParish = 'other_parish';
    case UnknownParish = 'unknown_parish';
    case HasChildren = 'has_children';
    case UnknownGroup = 'unknown_group';

    /** The interface text that explains the problem. */
    public function message(): string
    {
        return 'person_groups.problem.'.$this->value;
    }
}
