<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Scheduling;

use App\Modules\Scheduling\Contracts\SeriesProblem;
use App\Modules\Scheduling\Domain\SeriesRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The series rule as dates and wall times (FR-SER-006, FR-SER-008, FR-SER-009, ADR-0058 items 3 to 5). */
#[CoversClass(SeriesRules::class)]
final class SeriesRulesTest extends TestCase
{
    #[Requirement('FR-SER-006')]
    #[Requirement('FR-SER-008')]
    public function test_a_rule_yields_every_interval_from_the_first_date_up_to_and_including_the_last(): void
    {
        self::assertSame(['2027-01-03', '2027-01-10', '2027-01-17', '2027-01-24'], SeriesRules::dates('2027-01-03', 7, '2027-01-24'));
        self::assertSame(['2027-01-03', '2027-01-10', '2027-01-17'], SeriesRules::dates('2027-01-03', 7, '2027-01-23'));
        self::assertSame(['2027-02-27', '2027-02-28', '2027-03-01'], SeriesRules::dates('2027-02-27', 1, '2027-03-01'));
        self::assertSame(['2028-02-28', '2028-03-01'], SeriesRules::dates('2028-02-28', 2, '2028-03-01'), 'A leap day counts.');
    }

    /** @return iterable<string, array{string, int, string, string}> */
    public static function refusals(): iterable
    {
        yield 'no interval' => ['2027-01-03', 0, '2027-02-01', 'interval'];
        yield 'more than a year' => ['2027-01-03', 366, '2028-02-01', 'interval'];
        yield 'the last date is the first' => ['2027-01-03', 7, '2027-01-03', 'last_date'];
        yield 'the last date is before' => ['2027-01-03', 7, '2027-01-02', 'last_date'];
        yield 'the last date is no date' => ['2027-01-03', 7, '2027-02-30', 'last_date'];
        yield 'more than two years' => ['2027-01-03', 30, '2029-01-04', 'too_far'];
        yield 'exactly two years' => ['2027-01-03', 365, '2029-01-03', ''];
        yield 'more than 200 dates' => ['2027-01-01', 1, '2027-07-20', 'too_many'];
        yield '200 dates' => ['2027-01-01', 1, '2027-07-19', ''];
        yield 'the first date is no date' => ['2027-13-01', 7, '2028-01-01', 'invalid_date'];
    }

    #[DataProvider('refusals')]
    #[Requirement('FR-SER-006')]
    public function test_a_rule_is_refused_on_its_field(string $first, int $interval, string $last, string $problem): void
    {
        $dates = SeriesRules::dates($first, $interval, $last);
        self::assertSame($problem, is_string($dates) ? $dates : '');
        if (is_string($dates)) {
            self::assertSame($problem, SeriesProblem::from($dates)->value, 'Every refusal is a problem of the contracts.');
        }
    }

    #[Requirement('FR-SER-009')]
    #[Requirement('FR-SER-021')]
    public function test_the_edited_list_keeps_its_order_and_names_the_dates_the_user_removed(): void
    {
        self::assertSame(['2027-01-17', '2027-01-03', '2027-01-11'], SeriesRules::list(['2027-01-17', '2027-01-03', '2027-01-11']));
        self::assertSame('no_dates', SeriesRules::list([]));
        self::assertSame('invalid_date', SeriesRules::list(['2027-01-03', '3 January']));
        self::assertSame('duplicate_date', SeriesRules::list(['2027-01-03', '2027-01-03']));
        self::assertSame('too_many', SeriesRules::list(array_fill(0, 201, '2027-01-03')));
        self::assertSame(['2027-01-10'], SeriesRules::removed(['2027-01-03', '2027-01-10', '2027-01-17'], ['2027-01-17', '2027-01-03', '2027-01-11']));
    }

    #[Requirement('FR-SER-011')]
    public function test_an_occurrence_keeps_the_wall_times_of_the_source_on_its_date(): void
    {
        self::assertSame(['2027-03-28 10:00', '2027-03-28 11:30'], SeriesRules::occurrence('2027-03-28', '2027-03-21 10:00', '2027-03-21 11:30'));
        self::assertSame(['2027-10-31 22:00', '2027-11-01 01:00'], SeriesRules::occurrence('2027-10-31', '2027-10-24 22:00', '2027-10-25 01:00'), 'An end after midnight stays the next day.');
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-SER-010')]
    public function test_a_date_on_a_holiday_is_skipped_once_and_reported_with_every_name(): void
    {
        $dates = ['2027-03-19', '2027-03-26', '2027-04-02', '2027-04-09'];
        $holidays = ['2027-03-26' => ['Karfreitag', 'Frühlingsferien', 'Karfreitag'], '2027-04-02' => ['Frühlingsferien'], '2027-05-01' => ['Tag der Arbeit'], '2027-04-09' => []];

        self::assertSame(
            [['2027-03-19', '2027-04-09'], ['2027-03-26' => ['Karfreitag', 'Frühlingsferien'], '2027-04-02' => ['Frühlingsferien']]],
            SeriesRules::skip($dates, $holidays),
        );
        self::assertSame([$dates, []], SeriesRules::skip($dates, []));
        self::assertSame([[], []], SeriesRules::skip([], $holidays));
    }

    #[Requirement('FR-SER-010')]
    public function test_a_date_skipped_for_a_holiday_is_not_a_date_the_user_removed(): void
    {
        $rule = ['2027-03-19', '2027-03-26', '2027-04-02', '2027-04-09'];

        self::assertSame(['2027-04-02'], SeriesRules::removed($rule, ['2027-03-19', '2027-04-09'], ['2027-03-26']));
        self::assertSame(['2027-03-26', '2027-04-02'], SeriesRules::removed($rule, ['2027-03-19', '2027-04-09']));
        self::assertSame([], SeriesRules::removed($rule, ['2027-03-19', '2027-03-26', '2027-04-09'], ['2027-03-26', '2027-04-02']));
    }
}
