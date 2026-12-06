<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

/**
 * A sign-in name (FR-USR-004): 3 to 64 lower case letters, digits, dots, hyphens and underscores,
 * starting with a letter or digit. Names are compared lower-cased, so "Anna" and "anna" are one name.
 */
final class Username
{
    private const string PATTERN = '/^[a-z0-9][a-z0-9._-]{2,63}$/';

    /** The name as stored, or null when it is no valid username. */
    public static function normalise(string $given): ?string
    {
        $name = strtolower(trim($given));

        return preg_match(self::PATTERN, $name) === 1 ? $name : null;
    }
}
