<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

/**
 * The delay after failed sign-ins (NFR-SEC-034, ADR-0032 item 8): from the sixth failure within the
 * window, each attempt waits a delay that doubles with every failure, from 2 seconds up to 15
 * minutes. Nothing locks an account for good.
 */
final class SignInThrottle
{
    /** Seconds over which failures are counted. */
    public const int WINDOW = 900;

    /** Failures allowed before the first delay. */
    public const int FREE = 5;

    /** The longest delay in seconds. */
    public const int CAP = 900;

    public static function delay(int $failures): int
    {
        $over = $failures - self::FREE;
        if ($over <= 0) {
            return 0;
        }

        // 2 ** 10 seconds would pass the cap of 15 minutes.
        return $over >= 10 ? self::CAP : 2 ** $over;
    }

    /** Seconds an attempt at $now still has to wait after $failures, the last at $lastFailure. */
    public static function wait(int $failures, int $lastFailure, int $now): int
    {
        return max(0, $lastFailure + self::delay($failures) - $now);
    }
}
