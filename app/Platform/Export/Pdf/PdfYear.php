<?php

declare(strict_types=1);

namespace App\Platform\Export\Pdf;

use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;

/**
 * A year on one page (INT-EXP-016, ADR-0103 item 10): a column per month and a line per day, as a
 * year planner. In the calendar mode a day names its bookings, as many as fit; in the heat map mode it
 * is shaded by their number and shows it. Weekends are tinted, and a public or school holiday is
 * shaded and named.
 */
final class PdfYear
{
    private const float MARGIN = 28.0;

    private const float HEADER = 34.0;

    /**
     * @param  array<string, list<string>>  $bookings  the titles of the bookings on each local day, YYYY-MM-DD
     * @param  array<string, string>  $holidays  the name of the holiday on each local day
     * @param  string  $more  the text after the titles that fit, with `:count` for the rest
     */
    public function write(PdfDocument $document, string $title, int $year, array $bookings, array $holidays, bool $heat, string $locale, string $more): void
    {
        $document->page();
        $document->text(self::MARGIN, self::MARGIN + 12.0, $title, 12.0, true);
        $width = ($document->width - 2 * self::MARGIN) / 12;
        $height = ($document->height - 2 * self::MARGIN - self::HEADER) / 31;
        $monthName = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, 'LLLL');
        $weekday = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'UTC', null, 'EEEEEE');
        $highest = max(1, ...array_map(count(...), [[], ...array_values($bookings)]));
        $top = self::MARGIN + self::HEADER;
        $utc = new DateTimeZone('UTC');
        for ($month = 1; $month <= 12; $month++) {
            $x = self::MARGIN + ($month - 1) * $width;
            $first = new DateTimeImmutable(sprintf('%04d-%02d-01 12:00:00', $year, $month), $utc);
            $document->text($x + 2.0, $top - 5.0, (string) $monthName->format($first), 8.0, true);
            for ($day = 1, $days = (int) $first->format('t'); $day <= $days; $day++) {
                $date = $first->setDate($year, $month, $day);
                $key = $date->format('Y-m-d');
                $y = $top + ($day - 1) * $height;
                $titles = $bookings[$key] ?? [];
                $holiday = $holidays[$key] ?? null;
                $shade = match (true) {
                    $heat && $titles !== [] => 0.92 - 0.5 * count($titles) / $highest,
                    $holiday !== null => 0.82,
                    (int) $date->format('N') >= 6 => 0.92,
                    default => 1.0,
                };
                if ($shade < 1.0) {
                    $document->box($x, $y, $width, $height, $shade);
                }
                $document->frame($x, $y, $width, $height, 0.25, 0.6);
                $ink = $shade < 0.6 ? 1.0 : 0.0;
                $document->text($x + 1.5, $y + 5.6, sprintf('%d %s', $day, (string) $weekday->format($date)), 5.0, false, $ink);
                $this->day($document, $x + 16.0, $y, $width - 17.0, $height, $heat ? ($titles === [] ? [] : [(string) count($titles)]) : $titles, $holiday, $more, $ink);
            }
        }
    }

    /** @param  list<string>  $lines */
    private function day(PdfDocument $document, float $x, float $y, float $width, float $height, array $lines, ?string $holiday, string $more, float $ink): void
    {
        $font = $document->font();
        $size = 4.5;
        $fit = max(1, (int) floor(($height - 1.0) / ($size + 0.6)));
        $texts = $holiday === null ? $lines : [$holiday, ...$lines];
        if (count($texts) > $fit) {
            $rest = count($texts) - $fit + 1;
            $texts = [...array_slice($texts, 0, $fit - 1), str_replace(':count', (string) $rest, $more)];
        }
        foreach ($texts as $index => $text) {
            while ($text !== '' && $font->measure($text, $size) > $width) {
                $text = mb_substr($text, 0, -1);
            }
            $document->text($x, $y + ($index + 1) * ($size + 0.6), $text, $size, $index === 0 && $holiday !== null, $ink);
        }
    }
}
