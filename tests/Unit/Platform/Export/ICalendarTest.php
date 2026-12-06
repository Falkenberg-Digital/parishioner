<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\ICalendar;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(ICalendar::class)]
#[Requirement('INT-CAL-001')]
#[Requirement('FR-EVT-041')]
final class ICalendarTest extends TestCase
{
    public function test_a_calendar_with_one_event_names_start_end_title_and_location(): void
    {
        $event = ICalendar::event(
            'booking-7@pfarrei.example',
            new DateTimeImmutable('2026-12-06 09:00:00 UTC'),
            new DateTimeImmutable('2026-12-20 17:00:00 Europe/Zurich'),
            new DateTimeImmutable('2026-12-20 19:00:00 Europe/Zurich'),
            'Adventskonzert',
            'Saal, Pfarreizentrum',
            "Mit Chor.\nEintritt frei",
        );

        self::assertSame(implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Parishioner//EN',
            'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT',
            'UID:booking-7@pfarrei.example',
            'DTSTAMP:20261206T090000Z',
            'DTSTART:20261220T160000Z',
            'DTEND:20261220T180000Z',
            'SUMMARY:Adventskonzert',
            'LOCATION:Saal\, Pfarreizentrum',
            'DESCRIPTION:Mit Chor.\nEintritt frei',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]), ICalendar::calendar('-//Parishioner//EN', $event));
    }

    public function test_an_event_without_location_and_description_shows_neither(): void
    {
        $at = new DateTimeImmutable('2026-12-20 16:00:00 UTC');
        $event = ICalendar::event('a', $at, $at, $at->modify('+1 hour'), 'Probe', '', null);

        self::assertStringNotContainsString('LOCATION', $event);
        self::assertStringNotContainsString('DESCRIPTION', $event);
        self::assertSame(1, substr_count(ICalendar::calendar('p', $event), 'BEGIN:VEVENT'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function texts(): iterable
    {
        yield 'a comma and a semicolon' => ['Chor, Orgel; Apéro', 'Chor\, Orgel\; Apéro'];
        yield 'a backslash' => ['a\\b', 'a\\\\b'];
        yield 'line breaks of every kind' => ["a\r\nb\rc\nd", 'a\nb\nc\nd'];
        yield 'a line that would start a new property' => ["x\nEND:VEVENT", 'x\nEND:VEVENT'];
        yield 'control characters' => ["a\x00\x07b\tc", 'abc'];
    }

    #[DataProvider('texts')]
    public function test_text_cannot_end_its_line_or_its_value(string $value, string $text): void
    {
        self::assertSame($text, ICalendar::text($value));
        self::assertStringNotContainsString("\n", ICalendar::text($value));
    }

    /** @return iterable<string, array{string}> */
    public static function longLines(): iterable
    {
        yield 'ascii' => ['SUMMARY:'.str_repeat('a', 200)];
        yield 'two-octet characters across the limit' => ['SUMMARY:'.str_repeat('ä', 120)];
        yield 'four-octet characters across the limit' => ['SUMMARY:ab'.str_repeat('𝄞', 60)];
        yield 'exactly at the limit' => [str_repeat('a', 75)];
        yield 'short' => ['SUMMARY:Probe'];
    }

    #[DataProvider('longLines')]
    public function test_a_long_line_is_folded_at_75_octets_without_splitting_a_character(string $line): void
    {
        $folded = ICalendar::fold($line);

        foreach (explode("\r\n", $folded) as $index => $part) {
            self::assertLessThanOrEqual(75, strlen($part));
            self::assertTrue(mb_check_encoding($part, 'UTF-8'));
            self::assertSame($index > 0, str_starts_with($part, ' '));
        }
        self::assertSame($line, str_replace("\r\n ", '', $folded), 'Unfolding gives the line back.');
    }
}
