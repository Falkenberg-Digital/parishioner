<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

use DateTimeImmutable;

/** A series with its rule and its date list (FR-SER-015, FR-SER-019, ADR-0058 item 8). */
final readonly class SeriesRecord
{
    /**
     * @param  list<SeriesDate>  $dates  in the order of the list
     * @param  list<int>  $occurrences  the bookings that reference the series, by start
     */
    public function __construct(
        public int $id,
        public int $origin,
        public int $interval,
        public string $lastDate,
        public array $dates,
        public array $occurrences,
        public int $createdBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $generatedAt,
        public bool $skipPublicHolidays = false,
        public bool $skipSchoolHolidays = false,
    ) {}
}
