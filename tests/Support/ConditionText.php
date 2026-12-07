<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Scheduling\Contracts\BookingCondition;

/** Writes a condition of a booking query as one line, so that a test can state the tree it expects. */
final class ConditionText
{
    public static function of(BookingCondition $condition): string
    {
        if ($condition->fact !== null && $condition->test !== null) {
            $values = array_map(static fn (int|string|bool $value): string => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, $condition->values);
            $fact = $condition->fact->value.($condition->qualifier === null ? '' : "#{$condition->qualifier}");

            return trim("{$fact} {$condition->test->value} ".implode('|', $values));
        }
        $parts = array_map(self::of(...), $condition->parts);

        return $condition->type === BookingCondition::NOT ? "not({$parts[0]})" : "{$condition->type}(".implode(', ', $parts).')';
    }
}
