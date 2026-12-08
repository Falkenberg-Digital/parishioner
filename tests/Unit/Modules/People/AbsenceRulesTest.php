<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\People;

use App\Modules\People\Contracts\AbsenceBook;
use App\Modules\People\Contracts\AbsenceProblem;
use App\Modules\People\Domain\AbsenceDefaults;
use App\Modules\People\Domain\AbsenceRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(AbsenceRules::class)]
#[UsesClass(AbsenceProblem::class)]
final class AbsenceRulesTest extends TestCase
{
    #[Requirement('FR-ABS-001')]
    public function test_one_range_or_several_are_kept_in_the_order_of_their_first_day(): void
    {
        self::assertSame(['ranges' => [['2027-01-04', '2027-01-04']], 'problems' => []], AbsenceRules::ranges([['2027-01-04', '2027-01-04']]));
        self::assertSame(
            [['2027-01-04', '2027-01-05'], ['2027-02-01', '2027-02-03']],
            AbsenceRules::ranges([['2027-02-01', '2027-02-03'], ['2027-01-04', '2027-01-05']])['ranges'],
        );
    }

    /** @return iterable<string, array{list<array{0: string, 1: string}>, array<string, string>}> */
    public static function refused(): iterable
    {
        yield 'none' => [[], ['ranges' => 'no_range']];
        yield 'ends before it starts' => [[['2027-01-05', '2027-01-04']], ['ranges.0' => 'ends_before_start']];
        yield 'not a day' => [[['2027-02-30', '2027-03-01']], ['ranges.0' => 'invalid_day']];
        yield 'not a date' => [[['5.1.2027', '2027-01-06']], ['ranges.0' => 'invalid_day']];
        yield 'sharing a day' => [[['2027-01-04', '2027-01-06'], ['2027-01-06', '2027-01-08']], ['ranges.1' => 'ranges_overlap']];
        yield 'inside another' => [[['2027-01-01', '2027-01-31'], ['2027-01-10', '2027-01-12']], ['ranges.1' => 'ranges_overlap']];
        yield 'after a long one' => [[['2027-01-01', '2027-01-31'], ['2027-01-03', '2027-01-04'], ['2027-01-10', '2027-01-12']], ['ranges.1' => 'ranges_overlap', 'ranges.2' => 'ranges_overlap']];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $ranges
     * @param  array<string, string>  $problems
     */
    #[DataProvider('refused')]
    #[Requirement('FR-ABS-023')]
    public function test_a_range_that_ends_before_it_starts_or_shares_a_day_with_another_is_refused(array $ranges, array $problems): void
    {
        self::assertSame($problems, AbsenceRules::ranges($ranges)['problems']);
        foreach ($problems as $problem) {
            self::assertInstanceOf(AbsenceProblem::class, AbsenceProblem::from($problem));
        }
    }

    #[Requirement('FR-ABS-023')]
    public function test_ranges_that_touch_without_sharing_a_day_are_accepted(): void
    {
        self::assertSame([], AbsenceRules::ranges([['2027-01-04', '2027-01-06'], ['2027-01-07', '2027-01-08']])['problems']);
    }

    #[Requirement('FR-ABS-001')]
    public function test_an_absence_holds_at_most_twenty_ranges(): void
    {
        $days = array_map(static fn (int $day): array => [sprintf('2027-01-%02d', $day), sprintf('2027-01-%02d', $day)], range(1, 21));

        self::assertSame(AbsenceBook::RANGES, AbsenceRules::RANGES);
        self::assertSame([], AbsenceRules::ranges(array_slice($days, 0, 20))['problems']);
        self::assertSame(['ranges' => 'too_many_ranges'], AbsenceRules::ranges($days)['problems']);
    }

    public function test_the_key_of_the_ranges_names_each_range_once(): void
    {
        self::assertSame('2027-01-04..2027-01-04,2027-02-01..2027-02-03', AbsenceRules::key([['2027-01-04', '2027-01-04'], ['2027-02-01', '2027-02-03']]));
        self::assertTrue(AbsenceRules::day('2028-02-29'));
        self::assertFalse(AbsenceRules::day('2027-02-29'));
        self::assertFalse(AbsenceRules::day('x2027-02-01'));
        self::assertFalse(AbsenceRules::day('2027-02-01x'));
    }

    #[Requirement('FR-ABS-003')]
    #[Requirement('FR-ABS-006')]
    public function test_the_seven_types_and_the_nine_groups_ship(): void
    {
        self::assertSame(['leave', 'illness_or_accident', 'compensation', 'camp', 'free_time', 'further_training', 'military_or_civil_defence'], AbsenceDefaults::ABSENCE_TYPES);
        self::assertCount(9, AbsenceDefaults::STAFF_GROUPS);
    }
}
