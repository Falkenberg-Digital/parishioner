<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

enum TokenState: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
