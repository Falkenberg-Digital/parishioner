<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Platform\Localisation\Regional;
use App\Platform\Time\Clock;
use DateTimeImmutable;
use DateTimeZone;

/**
 * The tenant's wall clock for list definitions (ADR-0077 item 4): the local day that relative dates
 * count from, and the UTC instant of a local minute.
 */
final readonly class LocalTime
{
    public function __construct(private Regional $regional, private Clock $clock) {}

    /** The local day now, YYYY-MM-DD. */
    public function today(): string
    {
        return $this->clock->now()->setTimezone($this->zone())->format('Y-m-d');
    }

    /**
     * The UTC instant, `Y-m-d H:i:s`, of a local minute `YYYY-MM-DD HH:MM` (a day alone is its midnight), moved by whole minutes
     * and by calendar days. A minute that a change of the clocks skips counts as the minute after the
     * gap; one that it repeats counts as its second passing.
     */
    public function utc(string $minute, int $minutes = 0, int $days = 0): string
    {
        $local = new DateTimeImmutable($minute, $this->zone());
        if ($days !== 0) {
            $local = $local->modify(sprintf('%+d days', $days));
        }

        return $local->setTimezone(new DateTimeZone('UTC'))->modify(sprintf('%+d minutes', $minutes))->format('Y-m-d H:i:s');
    }

    private function zone(): DateTimeZone
    {
        return new DateTimeZone($this->regional->current()->timeZone);
    }
}
