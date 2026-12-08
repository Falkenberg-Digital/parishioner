<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

/**
 * The scope of an info monitor's token (ADR-0101 item 1): `list:` and the id of the saved list, so
 * that a list has one working token and a token names exactly one list.
 */
final class MonitorScope
{
    private const string PREFIX = 'list:';

    public static function of(int $list): string
    {
        return self::PREFIX.$list;
    }

    /** The list a scope names, or null for a scope that is not one of an info monitor. */
    public static function list(string $scope): ?int
    {
        return preg_match('/\Alist:([1-9]\d{0,17})\z/', $scope, $found) === 1 ? (int) $found[1] : null;
    }
}
