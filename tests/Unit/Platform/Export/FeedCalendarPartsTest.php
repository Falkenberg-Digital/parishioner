<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\FeedSettings;
use App\Platform\Export\ICalendar;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The parts of a calendar feed that need no database: time zones, offsets and default times (ADR-0102 items 7 and 8). */
#[CoversClass(ICalendar::class)]
#[CoversClass(FeedSettings::class)]
final class FeedCalendarPartsTest extends TestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function offsets(): iterable
    {
        yield 'UTC' => [0, '+0000'];
        yield 'Central Europe' => [3600, '+0100'];
        yield 'Central Europe in summer' => [7200, '+0200'];
        yield 'India' => [19_800, '+0530'];
        yield 'Newfoundland' => [-12_600, '-0330'];
        yield 'Hawaii' => [-36_000, '-1000'];
    }

    #[DataProvider('offsets')]
    #[Requirement('INT-CAL-017')]
    public function test_an_offset_is_written_as_hours_and_minutes(int $seconds, string $written): void
    {
        self::assertSame($written, ICalendar::offset($seconds));
    }

    #[Requirement('INT-CAL-017')]
    public function test_a_zone_names_its_state_at_the_start_and_both_switches_of_the_year(): void
    {
        $zone = ICalendar::zone('Europe/Zurich', new DateTimeImmutable('2027-01-10 00:00 UTC'), new DateTimeImmutable('2027-12-31 00:00 UTC'));

        self::assertStringStartsWith("BEGIN:VTIMEZONE\r\nTZID:Europe/Zurich\r\nBEGIN:STANDARD\r\nDTSTART:20270110T010000\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0100\r\nTZNAME:CET\r\n", $zone);
        self::assertStringContainsString("BEGIN:DAYLIGHT\r\nDTSTART:20270328T020000\r\nTZOFFSETFROM:+0100\r\nTZOFFSETTO:+0200\r\nTZNAME:CEST\r\nEND:DAYLIGHT\r\n", $zone);
        self::assertStringContainsString("BEGIN:STANDARD\r\nDTSTART:20271031T030000\r\nTZOFFSETFROM:+0200\r\nTZOFFSETTO:+0100\r\n", $zone);
        self::assertStringEndsWith("END:VTIMEZONE\r\n", $zone);
    }

    #[Requirement('INT-CAL-017')]
    public function test_a_zone_without_switches_has_one_observance(): void
    {
        $zone = ICalendar::zone('Asia/Kolkata', new DateTimeImmutable('2027-01-01 00:00 UTC'), new DateTimeImmutable('2027-12-31 00:00 UTC'));

        self::assertSame(1, substr_count($zone, 'BEGIN:STANDARD'));
        self::assertStringContainsString("TZOFFSETTO:+0530\r\n", $zone);
    }

    #[Requirement('INT-CAL-017')]
    public function test_a_local_time_is_the_wall_clock_of_the_zone_on_both_switch_days(): void
    {
        self::assertSame('20270328T010000', ICalendar::local(new DateTimeImmutable('2027-03-28 00:00 UTC'), 'Europe/Zurich'));
        self::assertSame('20270328T030000', ICalendar::local(new DateTimeImmutable('2027-03-28 01:00 UTC'), 'Europe/Zurich'));
        self::assertSame('20271031T020000', ICalendar::local(new DateTimeImmutable('2027-10-31 00:00 UTC'), 'Europe/Zurich'));
        self::assertSame('20271031T020000', ICalendar::local(new DateTimeImmutable('2027-10-31 01:00 UTC'), 'Europe/Zurich'));
    }

    #[Requirement('INT-CAL-016')]
    public function test_a_component_and_a_calendar_with_further_properties_are_folded_lines(): void
    {
        $event = ICalendar::component('VEVENT', ['UID:1', 'SUMMARY:'.str_repeat('x', 80)]);
        self::assertSame("BEGIN:VEVENT\r\nUID:1\r\nSUMMARY:".str_repeat('x', 67)."\r\n ".str_repeat('x', 13)."\r\nEND:VEVENT\r\n", $event);

        self::assertSame("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:p\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n{$event}END:VCALENDAR\r\n", ICalendar::calendarWith('p', ['METHOD:PUBLISH'], $event));
    }

    /** @return iterable<string, array{list<mixed>, ?array{string, string}}> */
    public static function pairs(): iterable
    {
        yield 'a day' => [['08:00', '22:00'], ['08:00', '22:00']];
        yield 'a minute' => [['10:00', '10:01'], ['10:00', '10:01']];
        yield 'the whole day' => [['00:00', '23:59'], ['00:00', '23:59']];
        yield 'start after end' => [['22:00', '08:00'], null];
        yield 'start equal to end' => [['10:00', '10:00'], null];
        yield 'one time' => [['10:00'], null];
        yield 'three times' => [['08:00', '10:00', '12:00'], null];
        yield 'seconds' => [['08:00:00', '22:00:00'], null];
        yield 'hour 24' => [['08:00', '24:00'], null];
        yield 'minute 60' => [['08:60', '22:00'], null];
        yield 'one digit' => [['8:00', '22:00'], null];
        yield 'not text' => [[800, 2200], null];
        yield 'empty' => [['', ''], null];
    }

    /**
     * @param  list<mixed>  $pair
     * @param  ?array{string, string}  $expected
     */
    #[DataProvider('pairs')]
    #[Requirement('INT-CAL-009')]
    public function test_default_times_are_two_times_of_day_with_the_start_first(array $pair, ?array $expected): void
    {
        self::assertSame($expected, FeedSettings::pair($pair));
    }
}
