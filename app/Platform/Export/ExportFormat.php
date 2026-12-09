<?php

declare(strict_types=1);

namespace App\Platform\Export;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;
use NumberFormatter;

/**
 * How the cells of an export read in the requesting account's locale and the tenant's time zone
 * (INT-EXP-024, ADR-0103 item 9): dates and times as the locale writes them, numbers with its decimal
 * separator, durations as hours and minutes.
 */
final readonly class ExportFormat
{
    private IntlDateFormatter $instant;

    private IntlDateFormatter $day;

    private NumberFormatter $number;

    public function __construct(public string $locale, public string $timeZone)
    {
        $this->instant = new IntlDateFormatter($locale, IntlDateFormatter::SHORT, IntlDateFormatter::SHORT, $timeZone);
        $this->day = new IntlDateFormatter($locale, IntlDateFormatter::SHORT, IntlDateFormatter::NONE, 'UTC');
        $this->number = new NumberFormatter($locale, NumberFormatter::DECIMAL);
    }

    public function text(ExportCell $cell): string
    {
        return match ($cell->kind) {
            ExportCellKind::Text => (string) $cell->value,
            ExportCellKind::Instant => (string) $this->instant->format((int) $cell->value),
            ExportCellKind::Day => (string) $this->day->format(new DateTimeImmutable($cell->value.' 12:00:00', new DateTimeZone('UTC'))),
            ExportCellKind::Minutes => self::duration((int) $cell->value),
            ExportCellKind::Number => (string) $this->number->format(is_numeric($cell->value) ? $cell->value + 0 : 0),
        };
    }

    /** A span of minutes as hours and minutes, `-1:05` before its start. */
    public static function duration(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $minutes = abs($minutes);

        return sprintf('%s%d:%02d', $sign, intdiv($minutes, 60), $minutes % 60);
    }
}
