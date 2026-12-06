<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why a change of a catalog is refused (ADR-0049 item 3, ADR-0057 item 4). */
enum CatalogProblem: string
{
    case InvalidName = 'invalid_name';
    case NameTaken = 'name_taken';
    case Needed = 'needed';
    case InvalidParent = 'invalid_parent';

    public function message(): string
    {
        return 'catalogs.problem.'.$this->value;
    }
}
