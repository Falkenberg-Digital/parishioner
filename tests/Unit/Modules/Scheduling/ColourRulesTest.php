<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Domain\ColourRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(ColourRules::class)]
#[Requirement('FR-SER-016')]
final class ColourRulesTest extends TestCase
{
    /** @return list<array{id: int, series: ?int, position: string}> */
    private static function rows(): array
    {
        return [
            ['id' => 1, 'series' => null, 'position' => 'none'],
            ['id' => 2, 'series' => 7, 'position' => 'first'],
            ['id' => 3, 'series' => 4, 'position' => 'member'],
            ['id' => 4, 'series' => 7, 'position' => 'member'],
            ['id' => 5, 'series' => 4, 'position' => 'first'],
            ['id' => 6, 'series' => null, 'position' => 'none'],
        ];
    }

    public function test_the_three_rules_are_offered(): void
    {
        self::assertSame(['single', 'series_member', 'first_occurrence'], ColourRules::RULES);
    }

    public function test_single_marks_the_bookings_that_are_no_occurrence(): void
    {
        $single = ['colour' => 1, 'stands' => 'single', 'number' => null];

        self::assertSame([1 => $single, 6 => $single], ColourRules::marks('single', self::rows()));
    }

    public function test_series_member_gives_all_occurrences_of_one_series_the_same_colour(): void
    {
        $marks = ColourRules::marks('series_member', self::rows());

        self::assertSame([2, 3, 4, 5], array_keys($marks));
        self::assertSame(['colour' => 1, 'stands' => 'series', 'number' => 1], $marks[2]);
        self::assertSame($marks[2], $marks[4]);
        self::assertSame(['colour' => 2, 'stands' => 'series', 'number' => 2], $marks[3]);
        self::assertSame($marks[3], $marks[5]);
    }

    public function test_the_colours_repeat_from_the_sixth_series_and_the_number_still_tells_them_apart(): void
    {
        $rows = array_map(static fn (int $series): array => ['id' => $series, 'series' => $series + 100, 'position' => 'first'], range(1, 11));

        $marks = ColourRules::marks('series_member', $rows);

        self::assertSame([1, 2, 3, 4, 5, 1, 2, 3, 4, 5, 1], array_column($marks, 'colour'));
        self::assertSame(range(1, 11), array_column($marks, 'number'));
    }

    public function test_first_occurrence_marks_the_first_of_each_series_only(): void
    {
        $first = ['colour' => 1, 'stands' => 'first', 'number' => null];

        self::assertSame([2 => $first, 5 => $first], ColourRules::marks('first_occurrence', self::rows()));
    }

    public function test_an_unknown_rule_and_an_empty_list_mark_nothing(): void
    {
        self::assertSame([], ColourRules::marks('weekday', self::rows()));
        self::assertSame([], ColourRules::marks('', self::rows()));
        self::assertSame([], ColourRules::marks('single', []));
    }
}
