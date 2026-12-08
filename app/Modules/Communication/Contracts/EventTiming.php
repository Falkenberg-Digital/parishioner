<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The publication period of an event post as its modes (FR-PUB-036, FR-PUB-037, ADR-0099 item 13):
 * a fixed start or end is a moment, a relative start a number of days before (negative) or after
 * the booking starts.
 */
final readonly class EventTiming
{
    public function __construct(
        public EventStartMode $startMode,
        public EventEndMode $endMode,
        public ?PostMoment $start = null,
        public int $offsetDays = 0,
        public ?PostMoment $end = null,
    ) {}
}
