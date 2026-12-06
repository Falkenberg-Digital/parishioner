<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

use RuntimeException;

/** The token names no open invitation; it says nothing about why (ADR-0037 item 4). */
final class InvitationNotValid extends RuntimeException
{
    public static function token(): self
    {
        return new self('The invitation is not valid.');
    }
}
