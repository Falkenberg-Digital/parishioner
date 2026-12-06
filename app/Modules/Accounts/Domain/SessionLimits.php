<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Domain;

use InvalidArgumentException;

/**
 * How long a session lasts (NFR-SEC-003, FR-USR-006, ADR-0032 item 9): it ends after an idle period
 * without a request and after an absolute lifetime, both set per tenant within fixed bounds.
 */
final readonly class SessionLimits
{
    public const int IDLE_MIN = 15;

    public const int IDLE_MAX = 10_080;

    public const int ABSOLUTE_MIN = 1_440;

    public const int ABSOLUTE_MAX = 129_600;

    public function __construct(public int $idleMinutes, public int $absoluteMinutes)
    {
        if ($idleMinutes < self::IDLE_MIN || $idleMinutes > self::IDLE_MAX || $absoluteMinutes < self::ABSOLUTE_MIN || $absoluteMinutes > self::ABSOLUTE_MAX) {
            throw new InvalidArgumentException('Session limits are 15 minutes to 7 days idle and 1 to 90 days in all.');
        }
    }

    /** Twelve hours idle and thirty days in all, the defaults of NFR-SEC-003. */
    public static function defaults(): self
    {
        return new self(720, 43_200);
    }

    /** Whether a session that started at $started and was last used at $lastUsed may still be used at $now (Unix seconds). */
    public function allows(int $started, int $lastUsed, int $now): bool
    {
        return $now <= $this->idleEndsAt($lastUsed) && $now <= $this->lifetimeEndsAt($started);
    }

    /** The last instant a session last used at $lastUsed may make its next request. */
    public function idleEndsAt(int $lastUsed): int
    {
        return $lastUsed + $this->idleMinutes * 60;
    }

    /** The last instant a session that started at $started may be used at all. */
    public function lifetimeEndsAt(int $started): int
    {
        return $started + $this->absoluteMinutes * 60;
    }
}
