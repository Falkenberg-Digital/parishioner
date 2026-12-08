<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Accounts;

use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Accounts\Contracts\CalendarDayProblem;
use App\Modules\Accounts\Domain\CalendarDayRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The values of a calendar day entry (FR-ADM-025, ADR-0067 items 1 and 2). */
#[CoversClass(CalendarDayRules::class)]
#[CoversClass(CalendarDayKind::class)]
#[CoversClass(CalendarDayProblem::class)]
final class CalendarDayRulesTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function labels(): iterable
    {
        yield 'spaces around it' => ["  Karfreitag \n", 'Karfreitag'];
        yield 'inner white space as one space' => ["Auffahrt   und\tBrücke", 'Auffahrt und Brücke'];
        yield 'nothing but spaces' => ['   ', null];
        yield 'the longest label' => [str_repeat('ä', 100), str_repeat('ä', 100)];
        yield 'one character too many' => [str_repeat('a', 101), null];
    }

    #[DataProvider('labels')]
    #[Requirement('FR-ADM-025')]
    public function test_a_label_is_trimmed_and_limited(string $given, ?string $label): void
    {
        self::assertSame($label, CalendarDayRules::label($given));
    }

    /** @return iterable<string, array{?string, string|false|null}> */
    public static function colours(): iterable
    {
        yield 'none' => [null, null];
        yield 'only spaces' => ['  ', null];
        yield 'upper case with spaces around it' => [' #A1B2C3 ', '#a1b2c3'];
        yield 'three digits' => ['#abc', false];
        yield 'a colour name' => ['red', false];
        yield 'a letter that is no hex digit' => ['#12345g', false];
        yield 'a second line' => ["#123456\n#", false];
    }

    #[DataProvider('colours')]
    #[Requirement('FR-ADM-025')]
    public function test_a_colour_is_optional_and_a_six_digit_hex_value(?string $given, string|false|null $colour): void
    {
        self::assertSame($colour, CalendarDayRules::colour($given));
    }

    /** @return iterable<string, array{string, string, list<string>|string}> */
    public static function spans(): iterable
    {
        yield 'one day' => ['2027-04-02', '2027-04-02', ['2027-04-02']];
        yield 'over the end of February' => ['2027-02-27', '2027-03-01', ['2027-02-27', '2027-02-28', '2027-03-01']];
        yield 'over a leap day' => ['2028-02-28', '2028-03-01', ['2028-02-28', '2028-02-29', '2028-03-01']];
        yield 'a day that does not exist' => ['2027-02-30', '2027-03-01', 'invalid_date'];
        yield 'an end that is no date' => ['2027-03-01', 'soon', 'invalid_date'];
        yield 'a date in another form' => ['27-3-1', '2027-03-01', 'invalid_date'];
        yield 'an end before the start' => ['2027-03-02', '2027-03-01', 'end_before_start'];
        yield 'one day too many' => ['2027-01-01', '2027-04-11', 'too_many_days'];
    }

    /** @param list<string>|string $span */
    #[DataProvider('spans')]
    #[Requirement('FR-ADM-025')]
    public function test_a_span_yields_every_date_or_names_its_problem(string $from, string $until, array|string $span): void
    {
        self::assertSame($span, CalendarDayRules::span($from, $until));
    }

    #[Requirement('FR-ADM-025')]
    public function test_the_longest_span_has_a_hundred_days(): void
    {
        $span = CalendarDayRules::span('2027-01-01', '2027-04-10');

        self::assertIsArray($span);
        self::assertCount(100, $span);
        self::assertSame(['2027-01-01', '2027-04-10'], [$span[0], $span[99]]);
    }

    #[Requirement('FR-SER-007')]
    #[Requirement('FR-CAL-061')]
    public function test_the_kinds_a_series_skips_are_the_two_holiday_kinds_and_the_print_kinds_name_a_channel(): void
    {
        self::assertSame([CalendarDayKind::PublicHoliday, CalendarDayKind::SchoolHoliday], CalendarDayKind::holidays());
        self::assertSame([CalendarDayKind::PrintSubmissionDeadline, CalendarDayKind::PrintIssueDate, CalendarDayKind::PrintValidityDate], CalendarDayKind::printDates());
        self::assertSame(CalendarDayRules::KINDS, array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::cases()));
        self::assertSame(CalendarDayRules::PRINT_KINDS, array_map(static fn (CalendarDayKind $kind): string => $kind->value, CalendarDayKind::printDates()));
        self::assertTrue(CalendarDayKind::PrintIssueDate->isPrintDate());
        self::assertFalse(CalendarDayKind::SchoolHoliday->isPrintDate());
    }

    /** @return iterable<string, array{string, ?int, ?int, bool}> */
    public static function scopes(): iterable
    {
        yield 'a holiday of every parish' => ['public_holiday', null, null, true];
        yield 'a holiday of one parish' => ['school_holiday', 4, null, true];
        yield 'a holiday of a print channel' => ['public_holiday', null, 2, false];
        yield 'a print date of its channel' => ['print_issue_date', null, 2, true];
        yield 'a print date without a channel' => ['print_submission_deadline', null, null, false];
        yield 'a print date of a parish' => ['print_validity_date', 4, 2, false];
    }

    #[DataProvider('scopes')]
    #[Requirement('FR-PUB-055')]
    public function test_a_print_date_belongs_to_its_channel_and_to_no_parish_and_a_holiday_to_no_channel(string $kind, ?int $parish, ?int $channel, bool $scoped): void
    {
        self::assertSame($scoped, CalendarDayRules::scoped($kind, $parish, $channel));
    }

    public function test_every_problem_names_its_text_and_its_field(): void
    {
        self::assertSame(
            ['kind', 'from', 'until', 'until', 'label', 'colour', 'parish', 'channel'],
            array_map(static fn (CalendarDayProblem $problem): string => $problem->field(), CalendarDayProblem::cases()),
        );
        self::assertSame('admin.holidays.problem.too_many_days', CalendarDayProblem::TooManyDays->message());
    }
}
