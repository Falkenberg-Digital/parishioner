<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** Why a new password is refused (NFR-SEC-007, ADR-0032 item 7); each names its interface text. */
enum PasswordProblem: string
{
    case TooShort = 'too_short';
    case TooLong = 'too_long';
    case Compromised = 'compromised';
    case MatchesIdentity = 'matches_identity';

    public function message(): string
    {
        return 'password.'.$this->value;
    }
}
