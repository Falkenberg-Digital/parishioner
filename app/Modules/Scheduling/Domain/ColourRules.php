<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * The colour rules of the booking list of phase P2 (FR-SER-016, ADR-0070): which bookings a rule
 * marks and with which of the chart colours. Works on plain values.
 *
 * @phpstan-type Row array{id: int, series: ?int, position: string}
 * @phpstan-type Mark array{colour: int, stands: string, number: ?int}
 */
final class ColourRules
{
    public const string SINGLE = 'single';

    public const string SERIES_MEMBER = 'series_member';

    public const string FIRST_OCCURRENCE = 'first_occurrence';

    public const array RULES = [self::SINGLE, self::SERIES_MEMBER, self::FIRST_OCCURRENCE];

    /** The number of chart colours of the design tokens. */
    public const int COLOURS = 5;

    /**
     * The mark of each booking the rule marks, by booking (ADR-0070 items 2 and 3). `stands` says
     * what the colour stands for: `single`, `first` or `series`, the last with the number of the
     * series in the list.
     *
     * @param  list<Row>  $rows  the bookings in the order of the list
     * @return array<int, Mark>
     */
    public static function marks(string $rule, array $rows): array
    {
        $marks = [];
        $numbers = [];
        foreach ($rows as $row) {
            $mark = match (true) {
                $rule === self::SINGLE && $row['series'] === null => ['colour' => 1, 'stands' => 'single', 'number' => null],
                $rule === self::FIRST_OCCURRENCE && $row['position'] === 'first' => ['colour' => 1, 'stands' => 'first', 'number' => null],
                $rule === self::SERIES_MEMBER && $row['series'] !== null => self::member($numbers[$row['series']] ??= count($numbers) + 1),
                default => null,
            };
            if ($mark !== null) {
                $marks[$row['id']] = $mark;
            }
        }

        return $marks;
    }

    /** @return Mark */
    private static function member(int $number): array
    {
        return ['colour' => ($number - 1) % self::COLOURS + 1, 'stands' => 'series', 'number' => $number];
    }
}
