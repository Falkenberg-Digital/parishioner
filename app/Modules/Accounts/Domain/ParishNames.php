<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

/**
 * The names of parishes and regions and the short code of a parish (ADR-0039 items 2 and 5): a name
 * is 1 to 100 characters after trimming and joining runs of white space; a short code is 1 to 10
 * letters and digits, stored in upper case.
 */
final class ParishNames
{
    /** Equal to the contract's limit, which the forms show. */
    public const int NAME_LENGTH = 100;

    public const int SHORT_CODE_LENGTH = 10;

    /** The name as stored, or null when it is empty or too long. */
    public static function name(string $given): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $given));

        return $name !== '' && mb_strlen($name) <= self::NAME_LENGTH ? $name : null;
    }

    /** The short code as stored, or null when it is not 1 to 10 letters and digits. */
    public static function shortCode(string $given): ?string
    {
        $code = strtoupper(trim($given));

        return preg_match('/^[A-Z0-9]{1,'.self::SHORT_CODE_LENGTH.'}$/', $code) === 1 ? $code : null;
    }
}
