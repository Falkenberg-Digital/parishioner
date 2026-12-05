<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Cases per property: 100 on a pull request, PROPERTY_RUNS (1,000 in the nightly run) otherwise
 * (guardrails, property tests).
 */
final class PropertyRuns
{
    public static function count(): int
    {
        $runs = getenv('PROPERTY_RUNS');

        return is_string($runs) && ctype_digit($runs) && (int) $runs >= 100 ? (int) $runs : 100;
    }
}
