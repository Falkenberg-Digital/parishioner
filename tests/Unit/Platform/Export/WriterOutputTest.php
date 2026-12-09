<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\Csv;
use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportFormat;
use App\Platform\Export\ExportTable;
use App\Platform\Export\Pdf\PdfDocument;
use App\Platform\Export\Pdf\PdfTable;
use App\Platform\Export\Pdf\PdfYear;
use App\Platform\Export\Pdf\TrueTypeFont;
use App\Platform\Export\SpreadsheetCell;
use App\Platform\Export\Xlsx;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\PdfText;
use Tests\Support\Requirement;
use ZipArchive;

/**
 * The files the writers produce, compared in full with a reviewed copy in `output/` (ADR-0103 items
 * 3, 4 and 10). The other tests say what a file must contain; these hold every byte of it, so a
 * changed position, size, shade or attribute is seen. A PDF is compared with its streams unpacked
 * and the embedded fonts as checksums, so the comparison does not depend on the zlib build. After a
 * deliberate change to a writer, read the difference and replace the copy.
 */
#[CoversClass(PdfDocument::class)]
#[CoversClass(PdfTable::class)]
#[CoversClass(PdfYear::class)]
#[CoversClass(Xlsx::class)]
#[CoversClass(Csv::class)]
#[UsesClass(TrueTypeFont::class)]
#[UsesClass(ExportCell::class)]
#[UsesClass(ExportFormat::class)]
#[UsesClass(ExportTable::class)]
#[UsesClass(SpreadsheetCell::class)]
final class WriterOutputTest extends TestCase
{
    use PdfText;

    private static function font(bool $bold = false): TrueTypeFont
    {
        return TrueTypeFont::file(dirname(__DIR__, 4).'/resources/fonts/DejaVuSans'.($bold ? '-Bold' : '').'.ttf');
    }

    private static function expected(string $name, string $actual): void
    {
        $path = __DIR__.'/output/'.$name;
        if (getenv('WRITE_EXPORT_OUTPUT') === '1') {
            file_put_contents($path, $actual);
        }
        self::assertStringEqualsFile($path, $actual);
    }

    /** A PDF as text: each object with its stream unpacked, a font file as its checksum. */
    private static function readable(string $file): string
    {
        $text = '';
        foreach (self::pdfObjects($file) as $number => $body) {
            $start = strpos($body, "\nstream\n");
            if ($start !== false) {
                $raw = substr($body, $start + 8, -strlen("\nendstream"));
                if (str_contains($body, '/FlateDecode')) {
                    self::assertSame("\x78\x9C", substr($raw, 0, 2), 'Packed at the default level of zlib.');
                }
                $unpacked = str_contains($body, '/FlateDecode') ? (string) gzuncompress($raw) : $raw;
                $stream = str_starts_with($unpacked, "\x00\x01\x00\x00") ? 'font sha256 '.hash('sha256', $unpacked) : $unpacked;
                $head = substr($body, 0, $start);
                self::assertStringContainsString('/Length '.strlen($raw).' ', $head.' ', "Object {$number} states the length of its stream.");
                $body = (string) preg_replace('#/Length \d+#', '/Length *', $head)."\nstream (".strlen($unpacked)." bytes unpacked)\n".$stream."\nendstream";
            }
            $text .= $body."\n";
        }
        self::assertSame(1, preg_match('/\nxref\n0 (\d+)\n0000000000 65535 f \n((?:\d{10} 00000 n \n)+)trailer\n/', $file, $xref), 'A table of 20-byte entries.');
        self::assertSame((int) $xref[1] - 1, substr_count($xref[2], "\n"));
        self::assertSame(1, preg_match('/trailer\n(.*)\nstartxref/', $file, $trailer));

        return $text.$trailer[1]."\n";
    }

    /** @param  list<int>  $weights */
    private static function table(PdfDocument $document, ExportTable $table, ?int $group, string $remark = '', array $weights = [1, 3, 2, 1, 1]): int
    {
        return (new PdfTable(
            $document,
            new ExportFormat('de_CH', 'Europe/Zurich'),
            $weights,
            $group,
            static fn (int $page): string => 'Seite '.$page,
            static fn (int $week, int $year): string => 'Woche '.$week.' '.$year,
            static fn (array $columns): string => 'Nicht gedruckt: '.implode(', ', $columns),
        ))->write($table, $remark);
    }

    /** @return list<list<ExportCell>> */
    private static function rows(): array
    {
        $rows = [];
        // Friday 26 March 2027, 18:00 in Zurich, then every third day: across a month, weeks and the switch to summer time.
        for ($index = 0; $index < 40; $index++) {
            $rows[] = [
                ExportCell::instant(1806080400 + 3 * 86400 * $index),
                ExportCell::text($index % 7 === 3 ? 'Ein sehr langer Titel eines Anlasses, der über mehrere Zeilen geht und am Ende gekürzt wird, weil er nicht passt' : 'Anlass '.($index + 1)),
                ExportCell::day('2027-04-'.sprintf('%02d', $index % 28 + 1)),
                ExportCell::minutes(90 * $index - 75),
                ExportCell::number($index * 1.5),
            ];
        }

        return $rows;
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-002')]
    #[Requirement('INT-EXP-010')]
    public function test_a_table_on_portrait_pages(): void
    {
        $document = new PdfDocument('a5', false, self::font(), self::font(true), 'Anlässe «2027»');

        self::assertSame(40, self::table($document, new ExportTable('Anlässe «2027»', ['Beginn', 'Titel', 'Tag', 'Dauer', 'Zahl', 'Raum', 'Notiz'], self::rows(), ['Quelle: Liste Anlässe', ''], static fn (): array => ['Ende der Liste']), 0, 'Für den Kirchenrat'));

        self::expected('table-a5.txt', self::readable($document->output()));
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_table_on_landscape_pages_without_groups(): void
    {
        $document = new PdfDocument('letter', true, self::font(), self::font(true));

        self::table($document, new ExportTable('', ['Beginn', 'Titel', 'Tag', 'Dauer', 'Zahl'], array_slice(self::rows(), 0, 6)), null);

        self::expected('table-letter.txt', self::readable($document->output()));
    }

    #[Requirement('INT-EXP-016')]
    public function test_the_year_overview_in_both_modes(): void
    {
        $bookings = [
            '2027-01-06' => ['Dreikönigsapéro'],
            '2027-03-28' => ['Ostern', 'Osterfrühstück', 'Taufe', 'Probe', 'Sitzung', 'Kurs mit einem sehr langen Namen'],
            '2027-12-24' => ['Christnachtfeier'],
        ];
        $holidays = ['2027-03-28' => 'Ostersonntag', '2027-08-01' => 'Bundesfeier', '2027-12-25' => 'Weihnachten'];
        foreach (['calendar' => false, 'heat' => true] as $mode => $heat) {
            $document = new PdfDocument('a4', true, self::font(), self::font(true), 'Jahr');
            (new PdfYear)->write($document, 'Jahresübersicht 2027', 2027, $bookings, $holidays, $heat, 'de_CH', 'und :count weitere');

            self::expected('year-'.$mode.'.txt', self::readable($document->output()));
        }
    }

    #[Requirement('INT-EXP-001')]
    public function test_the_drawing_primitives(): void
    {
        $document = new PdfDocument('a4', false, self::font(), self::font(true), '');
        $document->page();
        $document->text(-0.001, 10.5, 'Ab', 9.25, false, 0.5);
        $document->text(1, 2, 'Ab', 9, true);
        $document->line(1.005, 2, 3, 4.25);
        $document->line(1, 2, 3, 4, 1.5, 0.25);
        $document->box(5, 6, 7, 8, 0.75);
        $document->frame(5, 6, 7, 8);
        $document->frame(5, 6, 7, 8, 2, 0.5);
        // More than a hundred characters, in chunks of a hundred in the map; a no-break space shares the glyph of the space.
        $document->text(1, 50, implode('', array_map(mb_chr(...), range(0x41, 0x5A))).implode('', array_map(mb_chr(...), range(0x61, 0x7A))).implode('', array_map(mb_chr(...), range(0xC0, 0xFF))).implode('', array_map(mb_chr(...), range(0x391, 0x3A1))), 6);
        $document->text(1, 60, " \u{A0}a", 6);

        self::expected('primitives.txt', self::readable($document->output()));
    }

    #[Requirement('INT-EXP-014')]
    public function test_a_workbook(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        $rows = self::rows();
        $rows[] = [ExportCell::text('=1+1'), ExportCell::text(''), ExportCell::text("Zeile\u{1}<&>\"'"), ExportCell::number(-0.0), ExportCell::number(7)];
        self::assertSame(41, Xlsx::write($path, new ExportTable('/Anlässe: [2027] / * ? \\ und ein Titel, der zu lang ist', ['Beginn', 'Titel', 'Tag', 'Dauer', 'Zahl'], $rows, ['Quelle', 'Stand'], static fn (): array => ['Ende', 'Schluss']), 'Europe/Zurich'));

        $zip = new ZipArchive;
        self::assertTrue($zip->open($path));
        $parts = '';
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            $parts .= '== '.$name."\n".$zip->getFromName($name)."\n";
        }
        $zip->close();
        unlink($path);

        self::expected('workbook.txt', $parts);
    }

    #[Requirement('INT-EXP-011')]
    #[Requirement('INT-EXP-013')]
    public function test_both_csv_variants(): void
    {
        $format = new ExportFormat('de_CH', 'Europe/Zurich');
        $rows = [...array_slice(self::rows(), 0, 4), [ExportCell::text("Ein \"Zitat\", mit Komma\tund Tab\r\nund Zeile"), ExportCell::text('@SUM(A1)'), ExportCell::text(''), ExportCell::minutes(0), ExportCell::number(1234.5)]];
        foreach (['standard' => false, 'spreadsheet' => true] as $variant => $spreadsheet) {
            $out = fopen('php://memory', 'w+b');
            self::assertIsResource($out);
            self::assertSame(5, Csv::write($out, new ExportTable('Anlässe', ['Beginn', 'Titel', 'Tag', 'Dauer', 'Zahl'], $rows, ['Quelle, Liste'], static fn (): array => ['Ende']), $format, $spreadsheet));
            rewind($out);

            self::expected('csv-'.$variant.'.txt', (string) stream_get_contents($out));
        }
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-002')]
    public function test_a_table_without_groups_over_several_pages_with_long_notes(): void
    {
        $document = new PdfDocument('a5', false, self::font(), self::font(true), 'Lang');
        $note = str_repeat('Eine Bemerkung, die über die ganze Breite der Seite läuft und umbricht. ', 4);
        $rows = array_map(static fn (int $index): array => $index === 5 ? [ExportCell::empty(), ExportCell::empty(), ExportCell::empty()] : [ExportCell::text('Zeile '.$index), ExportCell::text(''), ExportCell::number($index)], range(1, 45));

        self::table($document, new ExportTable('Lang', ['', 'Eine Überschrift, die in der Spalte umbricht', 'Zahl'], $rows, array_fill(0, 3, $note), static fn (): array => array_fill(0, 30, $note)), null, $note, [0, 2]);

        self::expected('table-long.txt', self::readable($document->output()));
    }

    #[Requirement('INT-EXP-001')]
    public function test_columns_too_wide_for_the_page(): void
    {
        foreach (['first' => [9, 1], 'later' => [3, 3, 3, 1]] as $case => $weights) {
            $document = new PdfDocument('a5', false, self::font(), self::font(true));
            $headings = array_map(static fn (int $index): string => 'Spalte '.$index, range(1, count($weights)));
            self::table($document, new ExportTable('Breit', $headings, [array_map(ExportCell::text(...), $headings)]), null, '', $weights);

            self::expected('table-wide-'.$case.'.txt', self::readable($document->output()));
        }
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_text_wraps_to_exact_widths(): void
    {
        $font = self::font();
        $table = new PdfTable(new PdfDocument('a4', false, $font, self::font(true)), new ExportFormat('en', 'UTC'), [1], null, static fn (int $page): string => '', static fn (int $week, int $year): string => '', static fn (array $columns): string => '');

        self::assertSame(['one two', 'three'], $table->wrap(' one  two three ', $font->measure('one two', 8.0), 8.0, 3), 'A line as wide as the width fits.');
        self::assertSame(['abcd', 'efgh', 'ij'], $table->wrap('abcdefghij', $font->measure('abcd', 8.0), 8.0, 3));
        self::assertSame(['ab', 'cd', 'ef'], $table->wrap('ab cd ef', $font->measure('ab', 8.0), 8.0, 3), 'Three lines of three are kept whole.');
        $width = $font->measure('ab c', 8.0);
        self::assertSame(['ab c', 'dd e', 'ff g…'], $table->wrap('ab c dd e ff g hh', $width + $font->measure('…', 8.0), 8.0, 3));
        self::assertSame(['ab c', 'ab…'], $table->wrap('ab c ab c ab c', $font->measure('ab …', 8.0), 8.0, 2), 'The ellipsis replaces what does not fit, without a space before it.');
        self::assertSame(['ää', 'ä…'], $table->wrap('ää ää ää', $font->measure('ä…', 8.0), 8.0, 2), 'Shortened by character.');
        self::assertSame(['ä', '…'], $table->wrap('ä ä ä', $font->measure('ä', 8.0), 8.0, 2), 'Only the ellipsis, when nothing else fits.');
    }

    #[Requirement('INT-EXP-016')]
    public function test_the_year_overview_on_a_portrait_page_and_with_few_bookings(): void
    {
        $document = new PdfDocument('a4', false, self::font(), self::font(true), 'Jahr');
        (new PdfYear)->write($document, 'Jahr', 2028, ['2028-02-29' => ['Eins', 'Zwei', 'Drei', 'Vier', 'Fünf', 'Sechs'], '2028-07-01' => ['Ein Anlass mit einem Namen, der nicht in die Zelle passt']], ['2028-02-29' => 'Schalttag'], false, 'fr_CH', ':count de plus');
        self::expected('year-portrait.txt', self::readable($document->output()));

        $document = new PdfDocument('a5', true, self::font(), self::font(true), 'Jahr');
        (new PdfYear)->write($document, 'Jahr', 2028, ['2028-01-03' => ['Eins'], '2028-01-04' => ['Zwei']], [], true, 'en', ':count more');
        self::expected('year-heat-ones.txt', self::readable($document->output()));

        $document = new PdfDocument('a5', true, self::font(), self::font(true), 'Jahr');
        (new PdfYear)->write($document, 'Leer', 2028, [], [], true, 'it_CH', ':count altri');
        self::expected('year-empty.txt', self::readable($document->output()));
    }

    #[Requirement('INT-EXP-011')]
    #[Requirement('INT-EXP-024')]
    public function test_csv_is_standard_unless_asked_and_durations_read_as_hours(): void
    {
        $out = fopen('php://memory', 'w+b');
        self::assertIsResource($out);
        Csv::write($out, new ExportTable('T', ['A'], [[ExportCell::minutes(119)], [ExportCell::minutes(-61)], [ExportCell::minutes(-59)]]), new ExportFormat('de_CH', 'UTC'));
        rewind($out);

        self::assertSame("A\r\n1:59\r\n'-1:01\r\n'-0:59\r\n", stream_get_contents($out));
        self::assertSame('120:00', ExportFormat::duration(7200));
    }
}
