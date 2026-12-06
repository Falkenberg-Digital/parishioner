<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * The tenant's display name (ADR-0041 item 1): 1 to 100 characters after trimming and joining runs of
 * white space.
 */
final class TenantNames
{
    public const int LENGTH = 100;

    /** The name as stored, or null when it is empty, too long or not valid UTF-8. */
    public static function normalise(string $given): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $given));

        return $name !== '' && mb_strlen($name) <= self::LENGTH ? $name : null;
    }
}
