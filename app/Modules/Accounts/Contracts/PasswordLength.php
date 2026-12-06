<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/** The length a password must have (NFR-SEC-007, ADR-0032 item 7), counted in characters. */
final class PasswordLength
{
    public const int MIN = 12;

    public const int MAX = 128;

    /** The same rule for the browser's password managers, as the passwordrules attribute writes it. */
    public static function rules(): string
    {
        return 'minlength: '.self::MIN.'; maxlength: '.self::MAX.';';
    }
}
