<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The port that resolves the address of a map block while a post is saved (FR-PUB-024, ADR-0099
 * item 11): the location found, or null when the address cannot be resolved. Only the address leaves
 * the system.
 */
interface MapLookup
{
    public function resolve(string $address): ?MapLocation;
}
