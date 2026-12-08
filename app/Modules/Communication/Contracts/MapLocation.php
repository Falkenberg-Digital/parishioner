<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** An address resolved by the map service, with its coordinates in WGS 84 (FR-PUB-024, ADR-0099 item 11). */
final readonly class MapLocation
{
    public function __construct(
        public string $address,
        public float $latitude,
        public float $longitude,
    ) {}
}
