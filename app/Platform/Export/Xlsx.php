<?php

declare(strict_types=1);

namespace App\Platform\Export;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use ZipArchive;

/**
 * An XLSX workbook of one sheet (INT-EXP-014, ADR-0103 item 3): a header row, text as inline strings,
 * instants and days as date cells in the tenant's time zone, durations and numbers as numbers. The
 * notes of the export stand below the rows, after an empty one, so the first row stays the only
 * header. Written with PHP's zip extension; the sheet goes to a temporary file row by row.
 */
final class Xlsx
{
    public const string CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Days between 30 December 1899, the spreadsheet's day zero, and 1 January 1970. */
    private const int EPOCH_DAYS = 25569;

    private const int STYLE_HEADING = 1;

    private const int STYLE_INSTANT = 2;

    private const int STYLE_DAY = 3;

    private const int STYLE_DURATION = 4;

    /**
     * Writes the workbook into the file at the path.
     *
     * @return int the number of rows below the header
     */
    public static function write(string $path, ExportTable $table, string $timeZone): int
    {
        $sheet = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($sheet === false) {
            throw new RuntimeException('No temporary file for a sheet.');
        }
        try {
            $count = self::sheet($sheet, $table, new DateTimeZone($timeZone));
            $zip = new ZipArchive;
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The workbook could not be written.');
            }
            foreach (self::parts($table->title) as $name => $content) {
                $zip->addFromString($name, $content);
            }
            $zip->addFile($sheet, 'xl/worksheets/sheet1.xml');
            $zip->close();

            return $count;
        } finally {
            @unlink($sheet);
        }
    }

    private static function sheet(string $path, ExportTable $table, DateTimeZone $zone): int
    {
        $out = fopen($path, 'wb');
        if ($out === false) {
            throw new RuntimeException('The sheet could not be written.');
        }
        fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>');
        $line = 1;
        fwrite($out, self::row($line, array_map(ExportCell::text(...), $table->headings), $zone, self::STYLE_HEADING));
        $count = 0;
        foreach ($table->rows as $row) {
            fwrite($out, self::row(++$line, $row, $zone));
            $count++;
        }
        $line++;
        foreach ([...$table->notes, ...$table->closingNotes()] as $note) {
            fwrite($out, self::row(++$line, [ExportCell::text($note)], $zone));
        }
        fwrite($out, '</sheetData></worksheet>');
        fclose($out);

        return $count;
    }

    /** @param  list<ExportCell>  $cells */
    private static function row(int $line, array $cells, DateTimeZone $zone, int $style = 0): string
    {
        $xml = '<row r="'.$line.'">';
        foreach ($cells as $index => $cell) {
            $reference = self::column($index).$line;
            $xml .= match ($cell->kind) {
                ExportCellKind::Text => (string) $cell->value === ''
                    ? ''
                    : '<c r="'.$reference.'" t="inlineStr"'.($style === 0 ? '' : ' s="'.$style.'"').'><is><t xml:space="preserve">'.self::escape(SpreadsheetCell::text((string) $cell->value)).'</t></is></c>',
                ExportCellKind::Instant => self::number($reference, self::serial((int) $cell->value, $zone), self::STYLE_INSTANT),
                ExportCellKind::Day => self::number($reference, self::serial((new DateTimeImmutable($cell->value.' 00:00:00', new DateTimeZone('UTC')))->getTimestamp(), new DateTimeZone('UTC')), self::STYLE_DAY),
                ExportCellKind::Minutes => self::number($reference, (int) $cell->value / 1440, self::STYLE_DURATION),
                ExportCellKind::Number => self::number($reference, $cell->value, 0),
            };
        }

        return $xml.'</row>';
    }

    private static function number(string $reference, int|float|string $value, int $style): string
    {
        return '<c r="'.$reference.'"'.($style === 0 ? '' : ' s="'.$style.'"').'><v>'.(is_float($value) ? self::decimal($value) : $value).'</v></c>';
    }

    /** The spreadsheet's serial number of an instant, as the wall clock of the zone shows it. */
    public static function serial(int $seconds, DateTimeZone $zone): float
    {
        $local = $seconds + $zone->getOffset(new DateTimeImmutable('@'.$seconds));

        return $local / 86400 + self::EPOCH_DAYS;
    }

    /** The letters of a column, from 0: A, …, Z, AA, … */
    public static function column(int $index): string
    {
        $letters = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) {
            $letters = chr(65 + ($index - 1) % 26).$letters;
        }

        return $letters;
    }

    private static function decimal(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /** Text as XML character data, without the control characters XML does not allow. */
    public static function escape(string $text): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($clean ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @return array<string, string> the parts beside the sheet */
    private static function parts(string $title): array
    {
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $name = self::escape(mb_substr(trim((string) preg_replace('/[\\\\\/?*\[\]:]/u', ' ', $title)), 0, 31));

        return [
            '[Content_Types].xml' => $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $head.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="'.($name === '' ? 'Export' : $name).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => $head.'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<numFmts count="1"><numFmt numFmtId="164" formatCode="[h]:mm"/></numFmts>'
                .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
                .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
                .'<borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                .'<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                .'<xf numFmtId="22" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                .'<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
                .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs></styleSheet>',
        ];
    }
}
