<?php

declare(strict_types=1);

namespace App\Platform\Export;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Writes iCalendar text (RFC 5545) for calendar exports (INT-CAL-001, ADR-0061): instants in UTC,
 * text escaped, lines ended with CRLF and folded at 75 octets without splitting a character.
 */
final class ICalendar
{
    public const string MEDIA_TYPE = 'text/calendar; charset=utf-8';

    private const int LINE_OCTETS = 75;

    /** A calendar that holds the given events. */
    public static function calendar(string $product, string ...$events): string
    {
        return self::lines(['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:'.self::text($product), 'CALSCALE:GREGORIAN']).implode('', $events).self::lines(['END:VCALENDAR']);
    }

    /** One event; a location or description that is null or empty is left out. */
    public static function event(string $uid, DateTimeImmutable $stamp, DateTimeImmutable $start, DateTimeImmutable $end, string $summary, ?string $location = null, ?string $description = null): string
    {
        $lines = ['BEGIN:VEVENT', 'UID:'.self::text($uid), 'DTSTAMP:'.self::instant($stamp), 'DTSTART:'.self::instant($start), 'DTEND:'.self::instant($end), 'SUMMARY:'.self::text($summary)];
        foreach (['LOCATION' => $location, 'DESCRIPTION' => $description] as $name => $value) {
            if ($value !== null && $value !== '') {
                $lines[] = $name.':'.self::text($value);
            }
        }

        return self::lines([...$lines, 'END:VEVENT']);
    }

    /** A text value: backslash, semicolon and comma escaped, a line break as `\n`. */
    public static function text(string $value): string
    {
        $value = str_replace(['\\', ';', ','], ['\\\\', '\;', '\\,'], $value);

        return (string) preg_replace('/\r\n|\r|\n/', '\\n', (string) preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', '', $value));
    }

    public static function instant(DateTimeImmutable $instant): string
    {
        return $instant->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /** A content line folded so that no line is longer than 75 octets; continuation lines start with a space. */
    public static function fold(string $line): string
    {
        $folded = '';
        $length = 0;
        foreach (mb_str_split($line, 1, 'UTF-8') as $character) {
            $octets = strlen($character);
            if ($length + $octets > self::LINE_OCTETS) {
                $folded .= "\r\n ";
                $length = 1;
            }
            $folded .= $character;
            $length += $octets;
        }

        return $folded;
    }

    /** @param  list<string>  $lines */
    private static function lines(array $lines): string
    {
        return implode('', array_map(static fn (string $line): string => self::fold($line)."\r\n", $lines));
    }
}
