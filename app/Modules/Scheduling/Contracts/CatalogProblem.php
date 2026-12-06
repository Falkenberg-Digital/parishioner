<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Why a change of a role or service catalog is refused (ADR-0049 item 3). */
enum CatalogProblem: string
{
    case InvalidName = 'invalid_name';
    case NameTaken = 'name_taken';

    public function message(): string
    {
        return 'catalogs.problem.'.$this->value;
    }
}
