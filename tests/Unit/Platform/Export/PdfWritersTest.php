<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportFormat;
use App\Platform\Export\ExportTable;
use App\Platform\Export\Pdf\PdfDocument;
use App\Platform\Export\Pdf\PdfTable;
use App\Platform\Export\Pdf\PdfYear;
use App\Platform\Export\Pdf\TrueTypeFont;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\PdfText;
use Tests\Support\Requirement;

/** The PDF writer: fonts as subsets, pages, the table of a list and the year overview (ADR-0103 items 3 and 7). */
#[CoversClass(TrueTypeFont::class)]
#[CoversClass(PdfDocument::class)]
#[CoversClass(PdfTable::class)]
#[CoversClass(PdfYear::class)]
#[UsesClass(ExportCell::class)]
#[UsesClass(ExportFormat::class)]
#[UsesClass(ExportTable::class)]
final class PdfWritersTest extends TestCase
{
    use PdfText;

    private static ?TrueTypeFont $regular = null;

    private static ?TrueTypeFont $bold = null;

    private static function font(bool $bold = false): TrueTypeFont
    {
        $path = dirname(__DIR__, 4).'/resources/fonts/DejaVuSans'.($bold ? '-Bold' : '').'.ttf';

        return $bold ? (self::$bold ??= TrueTypeFont::file($path)) : (self::$regular ??= TrueTypeFont::file($path));
    }

    private static function document(string $format = 'a4', bool $landscape = false): PdfDocument
    {
        return new PdfDocument($format, $landscape, self::font(), self::font(true), 'Anlässe');
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-023')]
    public function test_the_font_maps_characters_to_glyphs_and_keeps_their_numbers_in_a_subset(): void
    {
        $font = self::font();
        $a = $font->glyph(ord('A'));

        self::assertSame('DejaVuSans', $font->name);
        self::assertSame(2048, $font->unitsPerEm);
        self::assertGreaterThan(0, $a);
        self::assertGreaterThan(0, $font->glyph(0x20AC), 'The euro sign.');
        self::assertGreaterThan(0, $font->glyph(0x0141), 'Ł, from Polish.');
        self::assertSame(0, $font->glyph(0x1F389), 'An emoji the font lacks prints as the missing glyph.');
        self::assertSame($font->width($a) * 10 / 1000, $font->measure('A', 10.0));
        self::assertSame(1000, $font->scaled($font->unitsPerEm));
        self::assertSame(2 * $font->measure('A', 10.0), $font->measure('AA', 10.0));

        $subset = $font->subset([0, $a]);
        self::assertSame("\x00\x01\x00\x00", substr($subset, 0, 4), 'A TrueType font.');
        foreach (['head', 'hhea', 'maxp', 'hmtx', 'loca', 'glyf'] as $table) {
            self::assertStringContainsString($table, substr($subset, 12, 16 * 12), "The subset keeps its {$table} table.");
        }
        self::assertLessThan(strlen($font->subset(range(0, 600))), strlen($subset));
        self::assertLessThan(strlen((string) file_get_contents(dirname(__DIR__, 4).'/resources/fonts/DejaVuSans.ttf')) / 10, strlen($subset), 'A tenth of the font, at most, for two glyphs.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_file_that_is_no_font_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        new TrueTypeFont('not a font');
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-002')]
    #[Requirement('INT-EXP-009')]
    #[Requirement('INT-EXP-023')]
    public function test_a_document_has_its_pages_its_size_and_text_that_copies_as_written(): void
    {
        $document = self::document('a5', true);
        $document->page();
        $document->text(10, 20, 'Grüezi «Zäme» – 5 €', 12);
        $document->line(10, 30, 100, 30);
        $document->box(10, 40, 20, 20, 0.9);
        $document->frame(10, 40, 20, 20);
        $document->page();
        $document->text(10, 20, 'Łódź', 10, true);
        $document->text(10, 30, '', 10);

        $file = $document->output();
        self::assertSame([['Grüezi «Zäme» – 5 €'], ['Łódź']], self::pdfPages($file));
        self::assertSame(2, $document->pageCount());
        self::assertStringContainsString('/MediaBox [0 0 595.28 419.53]', $file);
        self::assertStringContainsString('/Count 2', $file);
        self::assertStringContainsString('/Title <FEFF0041006E006C00E4007300730065>', $file);
    }

    #[Requirement('INT-EXP-002')]
    public function test_an_empty_document_still_has_one_page_and_an_unknown_size_is_refused(): void
    {
        self::assertSame([[]], self::pdfPages(self::document()->output()));
        $this->expectException(InvalidArgumentException::class);
        self::document('b5');
    }

    private static function table(ExportTable $table, PdfDocument $document, ?int $group = 0, string $remark = ''): int
    {
        return (new PdfTable(
            $document,
            new ExportFormat('de_CH', 'Europe/Zurich'),
            array_fill(0, count($table->headings), 2),
            $group,
            static fn (int $page): string => 'Seite '.$page,
            static fn (int $week, int $year): string => 'Woche '.$week.' '.$year,
            static fn (array $columns): string => 'Nicht gedruckt: '.implode(', ', $columns),
        ))->write($table, $remark);
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-002')]
    #[Requirement('INT-EXP-010')]
    public function test_a_table_repeats_its_header_on_each_page_and_groups_the_rows_by_month_and_week(): void
    {
        // Monday 1 March 2027, 09:00 in Zurich, then every day for two months.
        $rows = (static function (): iterable {
            for ($day = 0; $day < 61; $day++) {
                yield [ExportCell::instant(1803888000 + 86400 * $day), ExportCell::text('Anlass '.($day + 1))];
            }
        })();
        $document = self::document();

        self::assertSame(61, self::table(new ExportTable('Anlässe', ['Beginn', 'Titel'], $rows, ['Alle 61 Anlässe'], static fn (): array => ['Ende der Liste']), $document, 0, 'Für den Kirchenrat'));

        $pages = self::pdfPages($document->output());
        self::assertGreaterThan(1, count($pages));
        foreach ($pages as $number => $lines) {
            self::assertSame('Anlässe', $lines[0], 'Each page starts with the title.');
            self::assertContains('Beginn', $lines, 'Each page repeats the column headings.');
            self::assertContains('Seite '.($number + 1), $lines);
        }
        $all = array_merge(...$pages);
        self::assertContains('Für den Kirchenrat', $pages[0]);
        self::assertContains('Alle 61 Anlässe', $pages[0]);
        self::assertContains('Woche 9 2027', $all);
        self::assertContains('Woche 17 2027', $all);
        self::assertContains('Anlass 61', $all);
        self::assertSame('Ende der Liste', end($all) === 'Seite '.count($pages) ? $all[count($all) - 2] : end($all));
        self::assertCount(2, array_filter($all, static fn (string $line): bool => in_array($line, ['März 2027', 'April 2027'], true)), 'One heading for each month.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_columns_that_do_not_fit_are_left_out_and_named(): void
    {
        $headings = array_map(static fn (int $index): string => 'Spalte '.$index, range(1, 40));
        $document = self::document();

        self::table(new ExportTable('Breit', $headings, [array_map(ExportCell::text(...), $headings)]), $document, null);

        $lines = array_merge(...self::pdfPages($document->output()));
        self::assertNotContains('Spalte 40', array_slice($lines, 0, 3));
        $start = array_search('Nicht gedruckt: ', array_map(static fn (string $line): string => substr($line, 0, 16), $lines), true);
        self::assertIsInt($start);
        self::assertStringEndsWith(', Spalte 39, Spalte 40', implode(' ', array_slice($lines, $start, 4)), 'The note names every column left out, over as many lines as it takes.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_long_text_wraps_at_spaces_breaks_long_words_and_ends_with_an_ellipsis(): void
    {
        $table = new PdfTable(self::document(), new ExportFormat('en', 'UTC'), [1], null, static fn (int $page): string => '', static fn (int $week, int $year): string => '', static fn (array $columns): string => '');

        self::assertSame(['one two', 'three'], $table->wrap('one two three', self::font()->measure('one two', 8.0) + 0.1, 8.0, 3));
        self::assertSame(['a b'], $table->wrap("a\n  b", 100.0, 8.0, 3), 'Line breaks and runs of spaces become one space.');
        self::assertSame([], $table->wrap('', 100.0, 8.0, 3));
        $long = $table->wrap(str_repeat('x', 200), 40.0, 8.0, 2);
        self::assertCount(2, $long);
        self::assertStringEndsWith('…', $long[1]);
        foreach ($long as $line) {
            self::assertLessThanOrEqual(40.0, self::font()->measure($line, 8.0));
        }
    }

    #[Requirement('INT-EXP-016')]
    public function test_the_year_overview_has_a_column_for_each_month_and_names_holidays_and_bookings(): void
    {
        $document = self::document('a4', true);

        (new PdfYear)->write(
            $document,
            'Jahresübersicht 2027',
            2027,
            ['2027-03-20' => ['Konzert'], '2027-03-21' => ['Taufe', 'Probe', 'Sitzung', 'Apéro', 'Kurs']],
            ['2027-12-25' => 'Weihnachten'],
            false,
            'de_CH',
            '+:count',
        );

        $pages = self::pdfPages($document->output());
        self::assertCount(1, $pages);
        $lines = $pages[0];
        self::assertSame('Jahresübersicht 2027', $lines[0]);
        foreach (['Januar', 'Februar', 'Juni', 'Dezember', 'Konzert', 'Weihnachten'] as $text) {
            self::assertContains($text, $lines);
        }
        self::assertNotEmpty(array_filter($lines, static fn (string $line): bool => str_starts_with($line, '+')), 'A day with more bookings than fit says how many more.');

        $heat = self::document('a4', true);
        (new PdfYear)->write($heat, 'Jahresübersicht 2027', 2027, ['2027-03-21' => ['Taufe', 'Probe', 'Sitzung']], [], true, 'de_CH', '+:count');
        $lines = self::pdfPages($heat->output())[0];
        self::assertContains('3', $lines, 'The heat map shows the number of bookings instead of their titles.');
        self::assertNotContains('Taufe', $lines);
    }
}
