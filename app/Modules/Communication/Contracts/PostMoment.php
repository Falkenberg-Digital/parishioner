<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use DateTimeImmutable;

/**
 * A bound of a publication period as the editor gave it: a date, and a time of day or none
 * (FR-PUB-005, FR-PUB-006, ADR-0099 item 2). It is a wall time of the tenant's zone.
 */
final readonly class PostMoment
{
    /** @param string $date `Y-m-d`; @param ?string $time `H:i`, or null for the date alone */
    public function __construct(public string $date, public ?string $time) {}

    /** The moment, or null when the date or the time is not one. */
    public static function parse(string $date, ?string $time): ?self
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($day === false || $day->format('Y-m-d') !== $date) {
            return null;
        }
        if ($time === null || $time === '') {
            return new self($date, null);
        }
        $clock = DateTimeImmutable::createFromFormat('!H:i', $time);

        return $clock === false || $clock->format('H:i') !== $time ? null : new self($date, $time);
    }
}
