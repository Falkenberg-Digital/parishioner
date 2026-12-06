<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

/** A rule of the password policy that a password breaks; the contract's PasswordProblem has the same values. */
enum PasswordRule: string
{
    case TooShort = 'too_short';
    case TooLong = 'too_long';
    case Compromised = 'compromised';
    case MatchesIdentity = 'matches_identity';
}
