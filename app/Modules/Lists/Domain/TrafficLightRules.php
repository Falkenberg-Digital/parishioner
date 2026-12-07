<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * The checks of a traffic light (FR-LST-067, FR-LST-069, FR-LST-075, ADR-0083 item 3): one to
 * five conditions, each with a boundary, a colour and a label, no boundary twice and one from
 * zero, so that exactly one condition applies to every hit count.
 */
final class TrafficLightRules
{
    public const string NO_CONDITION = 'no_condition';

    public const string TOO_MANY_CONDITIONS = 'too_many_conditions';

    public const string BOUNDARY = 'boundary';

    public const string COLOUR = 'colour';

    public const string LABEL = 'label';

    public const string SAME_BOUNDARY = 'same_boundary';

    public const string UNCOVERED = 'uncovered';

    /**
     * The conditions as they are kept: trimmed and ordered by their boundary; null where one is not
     * of the shape of a condition.
     *
     * @param  array<array-key, mixed>  $conditions
     * @return ?list<array{from: int, colour: string, label: string}>
     */
    public static function read(array $conditions): ?array
    {
        $read = [];
        foreach ($conditions as $condition) {
            if (! is_array($condition)) {
                return null;
            }
            $from = $condition['from'] ?? null;
            $colour = $condition['colour'] ?? null;
            $label = $condition['label'] ?? '';
            if (is_string($from) && preg_match('/^\d{1,9}$/', $from) === 1) {
                $from = (int) $from;
            }
            if (! is_int($from) || ! is_string($colour) || ! is_string($label)) {
                return null;
            }
            $read[] = ['from' => $from, 'colour' => $colour, 'label' => trim($label)];
        }

        return $read;
    }

    /**
     * What is wrong with conditions in the order they were entered; none when they can be kept.
     *
     * @param  list<array{from: int, colour: string, label: string}>  $conditions
     * @param  list<string>  $colours
     * @return list<array{fault: string, conditions: list<int>, until: ?int}>
     */
    public static function problems(array $conditions, array $colours, int $most, int $labelLength, int $highest): array
    {
        if ($conditions === []) {
            return [self::fault(self::NO_CONDITION)];
        }
        if (count($conditions) > $most) {
            return [self::fault(self::TOO_MANY_CONDITIONS)];
        }
        $problems = [];
        $at = [];
        foreach ($conditions as $position => $condition) {
            if ($condition['from'] < 0 || $condition['from'] > $highest) {
                $problems[] = self::fault(self::BOUNDARY, [$position]);
            }
            if (! in_array($condition['colour'], $colours, true)) {
                $problems[] = self::fault(self::COLOUR, [$position]);
            }
            if ($condition['label'] === '' || mb_strlen($condition['label']) > $labelLength) {
                $problems[] = self::fault(self::LABEL, [$position]);
            }
            $at[$condition['from']][] = $position;
        }
        foreach ($at as $positions) {
            if (count($positions) > 1) {
                $problems[] = self::fault(self::SAME_BOUNDARY, $positions);
            }
        }
        $lowest = min(array_keys($at));
        if ($lowest > 0) {
            // The hit counts below the lowest boundary have no condition.
            $problems[] = self::fault(self::UNCOVERED, [], $lowest - 1);
        }

        return $problems;
    }

    /**
     * @param  list<array{from: int, colour: string, label: string}>  $conditions
     * @return list<array{from: int, colour: string, label: string}> from the lowest boundary to the highest
     */
    public static function ordered(array $conditions): array
    {
        usort($conditions, static fn (array $one, array $other): int => $one['from'] <=> $other['from']);

        return $conditions;
    }

    /**
     * @param  list<int>  $positions
     * @return array{fault: string, conditions: list<int>, until: ?int}
     */
    private static function fault(string $fault, array $positions = [], ?int $until = null): array
    {
        return ['fault' => $fault, 'conditions' => $positions, 'until' => $until];
    }
}
