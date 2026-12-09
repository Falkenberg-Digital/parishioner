<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\Csv;
use App\Platform\Export\ExportCell;
use App\Platform\Export\ExportCellKind;
use App\Platform\Export\ExportFileName;
use App\Platform\Export\ExportFormat;
use App\Platform\Export\ExportTable;
use App\Platform\Export\SpreadsheetCell;
use App\Platform\Export\Xlsx;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;
use ZipArchive;

/** The CSV and XLSX writers, the cells, their formats and the file names of exports (ADR-0103 items 2, 3, 8 and 9). */
#[CoversClass(Csv::class)]
#[CoversClass(Xlsx::class)]
#[CoversClass(ExportCell::class)]
#[CoversClass(ExportFormat::class)]
#[CoversClass(ExportTable::class)]
#[CoversClass(ExportFileName::class)]
#[UsesClass(SpreadsheetCell::class)]
final class ExportWritersTest extends TestCase
{
    private static function table(): ExportTable
    {
        // 20 March 2027, 18:30 UTC is 19:30 in Zurich.
        return new ExportTable('Anlässe', ['Beginn', 'Titel', 'Dauer', 'Tag', 'Zahl'], [
            [ExportCell::instant(1805567400), ExportCell::text('Konzert, "gross"'), ExportCell::minutes(90), ExportCell::day('2027-03-20'), ExportCell::number(1.5)],
            [ExportCell::instant(1805567400), ExportCell::text("=HYPERLINK(\"x\")\nzweite Zeile"), ExportCell::minutes(-65), ExportCell::day('2027-03-21'), ExportCell::number(1200)],
        ], ['Alle 2 Zeilen.'], static fn (): array => ['Einige Felder wurden weggelassen.']);
    }

    /** @return string the file a writer wrote into a memory stream */
    private static function csv(bool $spreadsheet): string
    {
        $out = fopen('php://memory', 'w+b');
        self::assertIsResource($out);
        self::assertSame(2, Csv::write($out, self::table(), new ExportFormat('de_CH', 'Europe/Zurich'), $spreadsheet));
        rewind($out);

        return (string) stream_get_contents($out);
    }

    #[Requirement('INT-EXP-011')]
    #[Requirement('INT-EXP-013')]
    #[Requirement('INT-EXP-023')]
    #[Requirement('INT-EXP-024')]
    #[Requirement('NFR-SEC-027')]
    public function test_the_standard_csv_is_utf8_with_commas_quotes_and_the_readers_formats(): void
    {
        self::assertSame(
            "Alle 2 Zeilen.\r\n"
            ."Beginn,Titel,Dauer,Tag,Zahl\r\n"
            ."\"20.03.27, 19:30\",\"Konzert, \"\"gross\"\"\",1:30,20.03.27,1.5\r\n"
            ."\"20.03.27, 19:30\",\"'=HYPERLINK(\"\"x\"\")\nzweite Zeile\",'-1:05,21.03.27,1’200\r\n"
            ."Einige Felder wurden weggelassen.\r\n",
            self::csv(false),
        );
        self::assertSame('text/csv; charset=utf-8; header=present', Csv::contentType(false));
    }

    #[Requirement('INT-EXP-011')]
    #[Requirement('INT-EXP-023')]
    public function test_the_csv_for_spreadsheets_is_utf16_with_a_byte_order_mark_and_tabs(): void
    {
        $file = self::csv(true);

        self::assertStringStartsWith("\xFF\xFE", $file);
        $text = mb_convert_encoding(substr($file, 2), 'UTF-8', 'UTF-16LE');
        self::assertStringContainsString("Beginn\tTitel\tDauer\tTag\tZahl\r\n", $text);
        self::assertStringContainsString("20.03.27, 19:30\t\"Konzert, \"\"gross\"\"\"\t1:30\t20.03.27\t1.5\r\n", $text);
        self::assertSame('text/csv; charset=utf-16le; header=present', Csv::contentType(true));
    }

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function lines(): iterable
    {
        yield 'plain' => [['a', 'b'], ',', "a,b\r\n"];
        yield 'separator' => [['a,b'], ',', "\"a,b\"\r\n"];
        yield 'quote' => [['say "hi"'], ',', "\"say \"\"hi\"\"\"\r\n"];
        yield 'line break' => [["one\ntwo"], ',', "\"one\ntwo\"\r\n"];
        yield 'carriage return' => [["one\rtwo"], ',', "\"one\rtwo\"\r\n"];
        yield 'tab in a tab file' => [["a\tb"], "\t", "\"a\tb\"\r\n"];
        yield 'comma in a tab file' => [['a,b'], "\t", "a,b\r\n"];
        yield 'formula' => [['=1+1'], ',', "'=1+1\r\n"];
        yield 'at sign' => [['@cmd'], ',', "'@cmd\r\n"];
        yield 'plus' => [['+41 61'], ',', "'+41 61\r\n"];
        yield 'empty' => [['', ''], ',', ",\r\n"];
    }

    /** @param  list<string>  $values */
    #[DataProvider('lines')]
    #[Requirement('INT-EXP-013')]
    #[Requirement('NFR-SEC-027')]
    public function test_a_value_keeps_the_row_structure_and_stays_text(array $values, string $separator, string $line): void
    {
        self::assertSame($line, Csv::line($values, $separator));
    }

    /** @return iterable<string, array{ExportCell, string, string}> */
    public static function cells(): iterable
    {
        yield 'text' => [ExportCell::text('Saal'), 'de_CH', 'Saal'];
        yield 'empty' => [ExportCell::empty(), 'en', ''];
        yield 'instant in German' => [ExportCell::instant(1805567400), 'de_CH', '20.03.27, 19:30'];
        yield 'instant in English' => [ExportCell::instant(1805567400), 'en', '3/20/27, 7:30 PM'];
        yield 'instant in French' => [ExportCell::instant(1805567400), 'fr_CH', '20.03.27 19:30'];
        yield 'day in Italian' => [ExportCell::day('2027-03-20'), 'it_CH', '20.03.27'];
        yield 'day in English' => [ExportCell::day('2027-12-31'), 'en', '12/31/27'];
        yield 'minutes' => [ExportCell::minutes(605), 'en', '10:05'];
        yield 'no minutes' => [ExportCell::minutes(0), 'en', '0:00'];
        yield 'decimal in German' => [ExportCell::number(1234.5), 'de_CH', '1’234.5'];
        yield 'decimal in English' => [ExportCell::number(1234.5), 'en', '1,234.5'];
        yield 'whole number' => [ExportCell::number(7), 'fr_CH', '7'];
    }

    #[DataProvider('cells')]
    #[Requirement('INT-EXP-024')]
    public function test_a_cell_reads_as_the_locale_writes_it(ExportCell $cell, string $locale, string $text): void
    {
        self::assertSame($text, str_replace(["\u{202F}", "\u{00A0}"], ' ', (new ExportFormat($locale, 'Europe/Zurich'))->text($cell)));
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_table_has_a_column_and_cells_keep_their_kind(): void
    {
        self::assertSame([ExportCellKind::Instant, 5], [ExportCell::instant(5)->kind, ExportCell::instant(5)->value]);
        self::assertSame([ExportCellKind::Day, '2027-01-01'], [ExportCell::day('2027-01-01')->kind, ExportCell::day('2027-01-01')->value]);
        self::assertSame([], (new ExportTable('t', ['a'], []))->closingNotes());
        $this->expectException(InvalidArgumentException::class);
        new ExportTable('t', [], []);
    }

    #[Requirement('INT-EXP-014')]
    #[Requirement('INT-EXP-015')]
    #[Requirement('INT-EXP-023')]
    public function test_the_workbook_has_one_sheet_one_header_row_and_typed_cells(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        try {
            self::assertSame(2, Xlsx::write($path, self::table(), 'Europe/Zurich'));
            $zip = new ZipArchive;
            self::assertTrue($zip->open($path));
            self::assertSame(
                ['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'],
                array_map(static fn (int $index): string => (string) $zip->getNameIndex($index), range(0, $zip->numFiles - 1)),
            );
            $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $workbook = (string) $zip->getFromName('xl/workbook.xml');
            $zip->close();
        } finally {
            unlink($path);
        }
        self::assertStringContainsString('<sheet name="Anlässe" sheetId="1" r:id="rId1"/>', $workbook);
        self::assertSame(5, substr_count($sheet, ' s="1">'), 'The header row, in bold, holds the five headings.');
        self::assertStringContainsString('<row r="1"><c r="A1" t="inlineStr" s="1"><is><t xml:space="preserve">Beginn</t></is></c>', $sheet);
        // 19:30 in Zurich on 20 March 2027 is day 46466 and 0.8125 of it.
        self::assertStringContainsString('<c r="A2" s="2"><v>46466.8125</v></c>', $sheet);
        self::assertStringContainsString('<t xml:space="preserve">Konzert, &quot;gross&quot;</t>', $sheet);
        self::assertStringContainsString('<c r="C2" s="4"><v>0.0625</v></c>', $sheet);
        self::assertStringContainsString('<c r="D2" s="3"><v>46466</v></c>', $sheet);
        self::assertStringContainsString('<c r="E2"><v>1.5</v></c>', $sheet);
        self::assertStringContainsString("<t xml:space=\"preserve\">&apos;=HYPERLINK(&quot;x&quot;)\nzweite Zeile</t>", $sheet);
        self::assertStringContainsString('<c r="E3"><v>1200</v></c>', $sheet);
        self::assertStringContainsString('<row r="5"><c r="A5" t="inlineStr"><is><t xml:space="preserve">Alle 2 Zeilen.</t>', $sheet);
        self::assertStringContainsString('<row r="6"><c r="A6" t="inlineStr"><is><t xml:space="preserve">Einige Felder wurden weggelassen.</t>', $sheet);
    }

    /** @return iterable<string, array{int, string}> */
    public static function columns(): iterable
    {
        yield 'first' => [0, 'A'];
        yield 'last single' => [25, 'Z'];
        yield 'first double' => [26, 'AA'];
        yield 'AZ' => [51, 'AZ'];
        yield 'BA' => [52, 'BA'];
        yield 'last double' => [701, 'ZZ'];
        yield 'first triple' => [702, 'AAA'];
    }

    #[DataProvider('columns')]
    #[Requirement('INT-EXP-014')]
    public function test_a_column_is_named_by_letters(int $index, string $letters): void
    {
        self::assertSame($letters, Xlsx::column($index));
    }

    #[Requirement('INT-EXP-014')]
    public function test_an_instant_becomes_the_serial_of_the_local_wall_clock_and_text_loses_what_xml_forbids(): void
    {
        $zurich = new DateTimeZone('Europe/Zurich');
        self::assertSame(25569.0, Xlsx::serial(0, new DateTimeZone('UTC')));
        // The night the clocks go forward: 01:00 UTC is 03:00 in Zurich.
        self::assertEqualsWithDelta(46474 + 3 / 24, Xlsx::serial((new DateTimeImmutable('2027-03-28 01:00 UTC'))->getTimestamp(), $zurich), 1e-9);
        self::assertEqualsWithDelta(46691 + 2 / 24, Xlsx::serial((new DateTimeImmutable('2027-10-31 01:00 UTC'))->getTimestamp(), $zurich), 1e-9);
        self::assertSame('a&lt;b&gt;&amp;c', Xlsx::escape("a<b>\x01&c"));
    }

    /** @return iterable<string, array{string, string}> */
    public static function parts(): iterable
    {
        yield 'umlauts' => ['Anlässe Zürich', 'Anlasse-Zurich'];
        yield 'sharp s' => ['Grüsse Straße', 'Grusse-Strasse'];
        yield 'French' => ['Fête de l’Église', 'Fete-de-l-Eglise'];
        yield 'ligatures' => ['Œuvre Æsir Øl', 'OEuvre-AEsir-Ol'];
        yield 'Polish' => ['Łódź', 'Lodz'];
        yield 'separators' => ['a/b\\c:d*e?f"g<h>i|j', 'a-b-c-d-e-f-g-h-i-j'];
        yield 'spaces at the ends' => ['  Liste  ', 'Liste'];
        yield 'only symbols' => ['***', ''];
        yield 'emoji' => ['Fest 🎉 2027', 'Fest-2027'];
        yield 'long' => [str_repeat('a', 70), str_repeat('a', 60)];
        yield 'cut at a hyphen' => [str_repeat('a', 59).' b', str_repeat('a', 59)];
    }

    #[DataProvider('parts')]
    #[Requirement('INT-EXP-022')]
    public function test_a_part_of_a_file_name_is_ascii_letters_digits_and_hyphens(string $text, string $part): void
    {
        self::assertSame($part, ExportFileName::part($text));
    }

    #[Requirement('INT-EXP-022')]
    public function test_a_file_name_names_the_list_the_kind_the_period_and_the_local_minute(): void
    {
        $at = new DateTimeImmutable('2027-03-20 18:30:59 UTC');

        self::assertSame('Anlasse_Liste_2027-01-01-2027-03-31_20270320-1930.pdf', ExportFileName::of('Anlässe', 'Liste', '2027-01-01--2027-03-31', $at, 'Europe/Zurich', 'pdf'));
        self::assertSame('Anlasse_Liste_20270320-1830.csv', ExportFileName::of('Anlässe', 'Liste', null, $at, 'UTC', 'csv'));
        self::assertSame('Liste_20270320-1830.xlsx', ExportFileName::of('🎉', 'Liste', '', $at, 'UTC', 'xlsx'));
    }
}
