<?php

declare(strict_types=1);

namespace App\Modules\People\Domain;

/**
 * The rules of the ranges of one absence, on plain values (FR-ABS-001, FR-ABS-023, ADR-0093 item 4):
 * one to twenty ranges of whole local days, each inclusive of its end day; a range that ends before
 * it starts, or two ranges that share a day, are refused; ranges that touch are accepted. The ranges
 * are kept in the order of their first day.
 */
final class AbsenceRules
{
    public const int RANGES = 20;

    /**
     * The ranges in order, or the problem of each refused range by its position as entered, or
     * `ranges` for the absence as a whole.
     *
     * @param  list<array{0: string, 1: string}>  $ranges  first and last day, YYYY-MM-DD
     * @return array{ranges: list<array{0: string, 1: string}>, problems: array<string, string>}
     */
    public static function ranges(array $ranges): array
    {
        $problems = [];
        if ($ranges === []) {
            $problems['ranges'] = 'no_range';
        } elseif (count($ranges) > self::RANGES) {
            $problems['ranges'] = 'too_many_ranges';
        }
        $valid = [];
        foreach ($ranges as $position => [$first, $last]) {
            if (! self::day($first) || ! self::day($last)) {
                $problems['ranges.'.$position] = 'invalid_day';
            } elseif ($last < $first) {
                $problems['ranges.'.$position] = 'ends_before_start';
            } else {
                $valid[$position] = [$first, $last];
            }
        }
        uasort($valid, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $previous = null;
        foreach ($valid as $position => $range) {
            if ($previous !== null && $range[0] <= $previous[1]) {
                $problems['ranges.'.$position] = 'ranges_overlap';
            }
            $previous = $previous === null || $range[1] > $previous[1] ? $range : $previous;
        }

        return ['ranges' => array_values($valid), 'problems' => $problems];
    }

    /**
     * The ranges as one text, `first..last` joined by commas, to compare two absences.
     *
     * @param  list<array{0: string, 1: string}>  $ranges
     */
    public static function key(array $ranges): string
    {
        return implode(',', array_map(static fn (array $range): string => $range[0].'..'.$range[1], $ranges));
    }

    /** Whether a text is a real date, YYYY-MM-DD. */
    public static function day(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1) {
            return false;
        }

        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
