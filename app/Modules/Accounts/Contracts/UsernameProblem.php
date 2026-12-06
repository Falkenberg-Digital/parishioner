<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** Why a username is refused (FR-USR-004, FR-USR-034); each names its interface text. */
enum UsernameProblem: string
{
    case Invalid = 'invalid';
    case Taken = 'taken';

    public function message(): string
    {
        return 'username.'.$this->value;
    }
}
