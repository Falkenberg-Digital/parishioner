<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * The host name that identifies a tenant (NFR-TEN-001): lower case, without port and without the
 * trailing dot of a fully qualified name. Anything that is not a plain DNS name identifies nobody.
 */
final class HostName
{
    private const string NAME = '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/';

    public static function normalise(string $host): ?string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? $host;
        $host = rtrim($host, '.');

        return preg_match(self::NAME, $host) === 1 ? $host : null;
    }
}
