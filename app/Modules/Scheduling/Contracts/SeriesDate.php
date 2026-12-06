<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/**
 * One date of a series with its outcome (FR-SER-013, ADR-0058 item 6): the occurrence created for it,
 * or why none was; the obstacles are the hard conflicts of a refusal or the warnings of a creation.
 */
final readonly class SeriesDate
{
    /**
     * @param  array<string, BookingProblem>  $problems  the fields a refusal names
     * @param  list<Obstacle>  $obstacles
     * @param  list<string>  $holidays  the names of the holidays that caused a skip, as they were
     */
    public function __construct(
        public string $date,
        public SeriesDateOutcome $outcome,
        public ?int $booking = null,
        public array $problems = [],
        public array $obstacles = [],
        public array $holidays = [],
    ) {}
}
