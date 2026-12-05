<?php

declare(strict_types=1);

namespace App\Platform\Time;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/** A clock that only moves when told to; used by every test kind except end-to-end. */
final class FrozenClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(DateTimeImmutable $now)
    {
        $this->now = $now->setTimezone(new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(DateInterval $interval): void
    {
        $this->now = $this->now->add($interval);
    }
}
