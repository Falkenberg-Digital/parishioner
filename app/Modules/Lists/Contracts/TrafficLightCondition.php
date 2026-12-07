<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * One condition of a traffic light (FR-LST-067, ADR-0083 item 2): it applies from its boundary up
 * to one below the next higher boundary of the light.
 */
final readonly class TrafficLightCondition
{
    /** @param int $from the lowest hit count the condition applies to */
    public function __construct(public int $from, public TrafficLightColour $colour, public string $label) {}
}
