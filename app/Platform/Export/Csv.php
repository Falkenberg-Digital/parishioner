<?php

declare(strict_types=1);

namespace App\Platform\Export;

/**
 * The two CSV variants (INT-EXP-011, INT-EXP-013, INT-EXP-023, ADR-0103 item 3). The standard one is
 * UTF-8 with commas; the one for spreadsheets is UTF-16LE with a byte order mark and tabs, which a
 * spreadsheet application opens with its columns and characters in every locale. Both quote by
 * RFC 4180, end lines with CRLF and keep a text that looks like a formula as text.
 */
final class Csv
{
    public const string STANDARD = 'csv';

    public const string SPREADSHEET = 'csv_spreadsheet';

    /** @param  resource  $out */
    public static function write($out, ExportTable $table, ExportFormat $format, bool $spreadsheet = false): int
    {
        $separator = $spreadsheet ? "\t" : ',';
        $put = $spreadsheet
            ? static fn (string $line): int|false => fwrite($out, mb_convert_encoding($line, 'UTF-16LE', 'UTF-8'))
            : static fn (string $line): int|false => fwrite($out, $line);
        if ($spreadsheet) {
            fwrite($out, "\xFF\xFE");
        }
        foreach ($table->notes as $note) {
            $put(self::line([$note], $separator));
        }
        $put(self::line($table->headings, $separator));
        $count = 0;
        foreach ($table->rows as $row) {
            $put(self::line(array_map(static fn (ExportCell $cell): string => $format->text($cell), $row), $separator));
            $count++;
        }
        foreach ($table->closingNotes() as $note) {
            $put(self::line([$note], $separator));
        }

        return $count;
    }

    /** @param  list<string>  $values */
    public static function line(array $values, string $separator = ','): string
    {
        return implode($separator, array_map(static fn (string $value): string => self::field(SpreadsheetCell::text($value), $separator), $values))."\r\n";
    }

    private static function field(string $value, string $separator): string
    {
        return strpbrk($value, $separator."\"\r\n") === false ? $value : '"'.str_replace('"', '""', $value).'"';
    }

    public static function contentType(bool $spreadsheet): string
    {
        return $spreadsheet ? 'text/csv; charset=utf-16le; header=present' : 'text/csv; charset=utf-8; header=present';
    }
}
