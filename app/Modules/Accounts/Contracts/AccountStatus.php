<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** The lifecycle of an account (NFR-SEC-043, ADR-0032 item 3). Only an active account signs in. */
enum AccountStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Deactivated = 'deactivated';

    public function maySignIn(): bool
    {
        return $this === self::Active;
    }
}
