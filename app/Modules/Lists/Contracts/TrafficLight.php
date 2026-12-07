<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/**
 * The traffic light of one account on one saved list (FR-LST-066, ADR-0083): its conditions from
 * the lowest boundary to the highest, and whether it hides while the list has no hit.
 */
final readonly class TrafficLight
{
    /** @param non-empty-list<TrafficLightCondition> $conditions ordered by their boundary, the first from 0 */
    public function __construct(public int $list, public array $conditions, public bool $hideAtZero) {}

    /** The position of the condition that applies to a hit count: the highest boundary not above it (ADR-0083 item 4). */
    public function applying(int $count): int
    {
        $applying = 0;
        foreach ($this->conditions as $position => $condition) {
            if ($condition->from <= $count) {
                $applying = $position;
            }
        }

        return $applying;
    }

    /** The highest hit count a condition applies to, or null for the last one, which has no end. */
    public function until(int $position): ?int
    {
        $next = $this->conditions[$position + 1] ?? null;

        return $next === null ? null : $next->from - 1;
    }
}
