<?php

declare(strict_types=1);

namespace App\Platform\Export\Pdf;

use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportCellKind;
use App\Platform\Export\ExportFormat;
use App\Platform\Export\ExportTable;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use IntlDateFormatter;

/**
 * An export as a table on PDF pages (INT-EXP-001, INT-EXP-002, INT-EXP-009, INT-EXP-010, ADR-0103
 * item 4). Every page carries the title and its number in the header and the column headings; the
 * remark and the notes stand once before the rows. Columns share the width by their weight; a page
 * too narrow for every column leaves out the last ones and says so. A row is grouped under the month
 * and the ISO week of the instant in its group column, and a cell wraps to at most three lines.
 */
final class PdfTable
{
    public const float MARGIN = 36.0;

    private const float SIZE = 8.0;

    private const float LEADING = 10.0;

    private const float PADDING = 3.0;

    private const int LINES = 3;

    /** The narrowest a column of weight 1 may be, in points. */
    private const float UNIT = 42.0;

    private float $y = 0.0;

    /** @var list<float> */
    private array $widths = [];

    /** @var list<string> */
    private array $headings = [];

    /**
     * @param  list<int>  $weights  the share of each column: 1 narrow, 2 medium, 3 wide
     * @param  ?int  $groupColumn  the column whose instant groups the rows by month and week; null for no groups
     * @param  Closure(int $page): string  $pageLabel
     * @param  Closure(int $week, int $year): string  $weekLabel
     * @param  Closure(list<string> $columns): string  $leftOut  the note that names the columns that did not fit
     */
    public function __construct(
        private readonly PdfDocument $document,
        private readonly ExportFormat $format,
        private readonly array $weights,
        private readonly ?int $groupColumn,
        private readonly Closure $pageLabel,
        private readonly Closure $weekLabel,
        private readonly Closure $leftOut,
    ) {}

    /** @return int the number of rows written */
    public function write(ExportTable $table, string $remark = ''): int
    {
        $fitting = $this->fit($table->headings);
        $notes = $table->notes;
        if ($fitting < count($table->headings)) {
            $notes[] = ($this->leftOut)(array_slice($table->headings, $fitting));
        }
        $this->headings = array_slice($table->headings, 0, $fitting);
        $this->newPage($table->title);
        foreach (array_filter([$remark, ...$notes], static fn (string $text): bool => $text !== '') as $paragraph) {
            foreach ($this->wrap($paragraph, $this->document->width - 2 * self::MARGIN, 9.0, PHP_INT_MAX) as $line) {
                $this->room($table->title, 12.0);
                $this->document->text(self::MARGIN, $this->y + 9.0, $line, 9.0);
                $this->y += 12.0;
            }
            $this->y += 4.0;
        }
        $this->headingRow();
        $zone = new DateTimeZone($this->format->timeZone);
        $month = new IntlDateFormatter($this->format->locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'LLLL y');
        $last = ['month' => '', 'week' => ''];
        $count = 0;
        foreach ($table->rows as $row) {
            $cell = $this->groupColumn === null ? null : ($row[$this->groupColumn] ?? null);
            if ($cell !== null && $cell->kind === ExportCellKind::Instant) {
                $start = (new DateTimeImmutable('@'.$cell->value))->setTimezone($zone);
                if ($start->format('Y-m') !== $last['month']) {
                    $this->group($table->title, (string) $month->format($start), 10.0);
                }
                if ($start->format('o-W') !== $last['week']) {
                    $this->group($table->title, ($this->weekLabel)((int) $start->format('W'), (int) $start->format('o')), 8.5);
                }
                $last = ['month' => $start->format('Y-m'), 'week' => $start->format('o-W')];
            }
            $this->row($table->title, array_slice($row, 0, $fitting));
            $count++;
        }
        $this->y += 6.0;
        foreach ($table->closingNotes() as $note) {
            foreach ($this->wrap($note, $this->document->width - 2 * self::MARGIN, 9.0, PHP_INT_MAX) as $line) {
                $this->room($table->title, 12.0);
                $this->document->text(self::MARGIN, $this->y + 9.0, $line, 9.0);
                $this->y += 12.0;
            }
        }

        return $count;
    }

    /**
     * Shares the usable width among the columns that fit, by weight.
     *
     * @param  list<string>  $headings
     * @return int how many columns fit
     */
    private function fit(array $headings): int
    {
        $usable = $this->document->width - 2 * self::MARGIN;
        $fitting = 0;
        $needed = 0.0;
        foreach (array_keys($headings) as $index) {
            $weight = max(1, $this->weights[$index] ?? 1);
            if ($needed + $weight * self::UNIT > $usable && $fitting > 0) {
                break;
            }
            $needed += $weight * self::UNIT;
            $fitting++;
        }
        $total = array_sum(array_map(fn (int $index): int => max(1, $this->weights[$index] ?? 1), range(0, $fitting - 1)));
        $this->widths = array_map(fn (int $index): float => $usable * max(1, $this->weights[$index] ?? 1) / $total, range(0, $fitting - 1));

        return $fitting;
    }

    private function newPage(string $title): void
    {
        $this->document->page();
        $top = self::MARGIN;
        if ($title !== '') {
            $this->document->text(self::MARGIN, $top + 11.0, $title, 11.0, true);
        }
        $label = ($this->pageLabel)($this->document->pageCount());
        $font = $this->document->font();
        $this->document->text($this->document->width - self::MARGIN - $font->measure($label, 8.0), $top + 11.0, $label, 8.0, false, 0.35);
        $this->document->line(self::MARGIN, $top + 16.0, $this->document->width - self::MARGIN, $top + 16.0, 0.5, 0.6);
        $this->y = $top + 24.0;
    }

    private function headingRow(): void
    {
        $lines = $this->lines($this->headings, true);
        $height = max(1, ...array_map(count(...), $lines)) * self::LEADING + 2 * self::PADDING;
        $this->document->box(self::MARGIN, $this->y, $this->document->width - 2 * self::MARGIN, $height, 0.9);
        $this->cells($lines, $height, true);
    }

    /** Ensures room for a height below the current line, or starts a new page with the headings. */
    private function room(string $title, float $height, bool $headings = false): void
    {
        if ($this->y + $height <= $this->document->height - self::MARGIN) {
            return;
        }
        $this->newPage($title);
        if ($headings) {
            $this->headingRow();
        }
    }

    private function group(string $title, string $text, float $size): void
    {
        $this->room($title, $size + 8.0 + 3 * self::LEADING, true);
        $this->y += 3.0;
        $this->document->text(self::MARGIN, $this->y + $size, $text, $size, true);
        $this->y += $size + 5.0;
    }

    /** @param  list<ExportCell>  $row */
    private function row(string $title, array $row): void
    {
        $texts = array_map(fn (ExportCell $cell): string => $this->format->text($cell), $row);
        $lines = $this->lines($texts, false);
        $height = max(1, ...array_map(count(...), $lines)) * self::LEADING + 2 * self::PADDING;
        $this->room($title, $height, true);
        $this->cells($lines, $height, false);
    }

    /**
     * @param  list<list<string>>  $lines
     */
    private function cells(array $lines, float $height, bool $bold): void
    {
        $x = self::MARGIN;
        foreach ($lines as $index => $cell) {
            foreach ($cell as $number => $line) {
                $this->document->text($x + self::PADDING, $this->y + self::PADDING + ($number + 1) * self::LEADING - 2.5, $line, self::SIZE, $bold);
            }
            $x += $this->widths[$index];
        }
        $this->y += $height;
        $this->document->line(self::MARGIN, $this->y, $this->document->width - self::MARGIN, $this->y, 0.25, 0.75);
    }

    /**
     * @param  list<string>  $texts
     * @return list<list<string>>
     */
    private function lines(array $texts, bool $bold): array
    {
        $lines = [];
        foreach ($texts as $index => $text) {
            $lines[] = $this->wrap($text, $this->widths[$index] - 2 * self::PADDING, self::SIZE, self::LINES, $bold);
        }

        return $lines;
    }

    /**
     * Breaks a text into lines that fit a width, at spaces where it can; the last allowed line ends
     * with an ellipsis when text is left.
     *
     * @return list<string>
     */
    public function wrap(string $text, float $width, float $size, int $most, bool $bold = false): array
    {
        $font = $this->document->font($bold);
        $lines = [];
        $current = '';
        $split = preg_split('/\s+/u', trim((string) preg_replace('/\s+/u', ' ', $text)));
        $words = $split === false ? [] : $split;
        foreach ($words as $word) {
            $candidate = $current === '' ? $word : $current.' '.$word;
            if ($font->measure($candidate, $size) <= $width) {
                $current = $candidate;

                continue;
            }
            if ($current !== '') {
                $lines[] = $current;
            }
            // A word longer than the width is broken where it reaches the edge.
            $current = '';
            foreach (mb_str_split($word) as $character) {
                if ($current !== '' && $font->measure($current.$character, $size) > $width) {
                    $lines[] = $current;
                    $current = '';
                }
                $current .= $character;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }
        if (count($lines) <= $most) {
            return $lines;
        }
        $kept = array_slice($lines, 0, $most);
        $end = $kept[$most - 1];
        while ($end !== '' && $font->measure($end.'…', $size) > $width) {
            $end = mb_substr($end, 0, -1);
        }
        $kept[$most - 1] = rtrim($end).'…';

        return array_values($kept);
    }
}
