<?php

declare(strict_types=1);

namespace Tests\Support;

/** Reads a PDF the export wrote: its objects through the cross-reference table, and the text of each page as a reader copies it. */
trait PdfText
{
    /**
     * The objects of a file by number, after checking that the cross-reference table points at each.
     *
     * @return array<int, string>
     */
    protected static function pdfObjects(string $file): array
    {
        self::assertStringStartsWith("%PDF-1.7\n", $file);
        self::assertStringEndsWith("%%EOF\n", $file);
        self::assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $file, $start));
        $xref = (int) $start[1];
        self::assertSame('xref', substr($file, $xref, 4));
        self::assertSame(1, preg_match('/^xref\n0 (\d+)\n/', substr($file, $xref), $size));
        $objects = [];
        for ($number = 1; $number < (int) $size[1]; $number++) {
            $offset = (int) substr($file, $xref + strlen("xref\n0 {$size[1]}\n") + 20 * $number, 10);
            self::assertStringStartsWith($number.' 0 obj', substr($file, $offset), "Object {$number} is where the table says.");
            $end = (int) strpos($file, "\nendobj\n", $offset);
            $objects[$number] = substr($file, $offset, $end - $offset);
        }

        return $objects;
    }

    /**
     * The text of each page, read back through the maps to Unicode as a reader copies it.
     *
     * @return list<list<string>> lines of text by page
     */
    protected static function pdfPages(string $file): array
    {
        $objects = self::pdfObjects($file);
        $unicode = [];
        foreach ($objects as $body) {
            if (preg_match('#/Subtype /Type0 .*/ToUnicode (\d+) 0 R#', $body, $match) === 1) {
                preg_match_all('/<([0-9A-F]{4})> <([0-9A-F]+)>/', $objects[(int) $match[1]], $pairs, PREG_SET_ORDER);
                $map = [];
                foreach ($pairs as [, $glyph, $text]) {
                    $map[$glyph] = mb_convert_encoding((string) hex2bin($text), 'UTF-8', 'UTF-16BE');
                }
                $unicode[] = $map;
            }
        }
        self::assertCount(2, $unicode, 'A regular and a bold font.');
        $pages = [];
        foreach ($objects as $body) {
            if (preg_match('#/Type /Page /Parent .* /Contents (\d+) 0 R#', $body, $match) !== 1) {
                continue;
            }
            $stream = $objects[(int) $match[1]];
            $packed = substr($stream, (int) strpos($stream, "stream\n") + 7, -strlen("\nendstream"));
            $content = (string) gzuncompress($packed);
            preg_match_all('#/F([RB]) [\d.]+ Tf [\d.]+ [\d.]+ Td <([0-9A-F]*)> Tj#', $content, $texts, PREG_SET_ORDER);
            $lines = [];
            foreach ($texts as [, $key, $hex]) {
                $map = $unicode[$key === 'R' ? 0 : 1];
                $lines[] = implode('', array_map(static fn (string $glyph): string => $map[$glyph] ?? '?', str_split($hex, 4)));
            }
            $pages[] = $lines;
        }

        return $pages;
    }
}
