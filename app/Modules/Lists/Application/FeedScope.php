<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Accounts\Contracts\FeedFormat;

/** The scope of a feed token (ADR-0102 item 3): `list:`, the saved list's id, and the format. */
final class FeedScope
{
    public static function of(int $list, FeedFormat $format): string
    {
        return 'list:'.$list.':'.$format->value;
    }

    /** @return ?array{int, FeedFormat} the list and the format a scope names, or null */
    public static function read(string $scope): ?array
    {
        if (preg_match('/\Alist:([1-9]\d{0,17}):([a-z_]{1,40})\z/', $scope, $found) !== 1) {
            return null;
        }
        $format = FeedFormat::tryFrom($found[2]);

        return $format === null ? null : [(int) $found[1], $format];
    }
}
