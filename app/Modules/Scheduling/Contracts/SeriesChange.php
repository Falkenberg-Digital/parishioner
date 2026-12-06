<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** The result of a series-wide change for one occurrence (ADR-0058 item 10): saved, or refused and why. */
final readonly class SeriesChange
{
    public function __construct(
        public int $booking,
        public ?BookingProblems $problems = null,
    ) {}
}
