<?php

declare(strict_types=1);

namespace App\Platform\Export\Pdf;

use RuntimeException;

/**
 * A TrueType font read for a PDF (ADR-0103 item 3): the glyph of each character, the advance widths
 * in thousandths of an em, the metrics of the font descriptor, and a subset that keeps only the
 * outlines a document uses while keeping every glyph number, so text is written by glyph number
 * (Identity-H) and the file stays small.
 */
final class TrueTypeFont
{
    /** @var array<string, array{int, int}> offset and length by table tag */
    private array $tables = [];

    /** @var array<int, int> glyph by code point */
    private array $glyphs = [];

    /** @var list<int> advance width by glyph, in font units */
    private array $advances = [];

    public readonly int $unitsPerEm;

    public readonly int $ascent;

    public readonly int $descent;

    public readonly int $capHeight;

    /** @var array{int, int, int, int} */
    public readonly array $box;

    public readonly string $name;

    private readonly int $glyphCount;

    private readonly bool $longOffsets;

    public function __construct(private readonly string $data)
    {
        if (strlen($data) < 12 || ! in_array(substr($data, 0, 4), ["\x00\x01\x00\x00", 'true'], true)) {
            throw new RuntimeException('Not a TrueType font.');
        }
        $count = $this->u16(4);
        for ($i = 0; $i < $count; $i++) {
            $entry = 12 + 16 * $i;
            $this->tables[substr($data, $entry, 4)] = [$this->u32($entry + 8), $this->u32($entry + 12)];
        }
        foreach (['head', 'hhea', 'maxp', 'hmtx', 'loca', 'glyf', 'cmap'] as $required) {
            if (! isset($this->tables[$required])) {
                throw new RuntimeException('The font lacks its '.$required.' table.');
            }
        }
        $head = $this->tables['head'][0];
        $this->unitsPerEm = $this->u16($head + 18);
        $this->box = [$this->s16($head + 36), $this->s16($head + 38), $this->s16($head + 40), $this->s16($head + 42)];
        $this->longOffsets = $this->s16($head + 50) === 1;
        $hhea = $this->tables['hhea'][0];
        $this->ascent = $this->s16($hhea + 4);
        $this->descent = $this->s16($hhea + 6);
        $this->glyphCount = $this->u16($this->tables['maxp'][0] + 4);
        $metrics = $this->u16($hhea + 34);
        $hmtx = $this->tables['hmtx'][0];
        $last = 0;
        for ($glyph = 0; $glyph < $this->glyphCount; $glyph++) {
            $last = $glyph < $metrics ? $this->u16($hmtx + 4 * $glyph) : $last;
            $this->advances[] = $last;
        }
        $os2 = $this->tables['OS/2'][0] ?? null;
        $this->capHeight = $os2 !== null && $this->u16($os2) >= 2 ? $this->s16($os2 + 88) : $this->ascent;
        $this->name = $this->postScriptName();
        $this->readCmap();
    }

    public static function file(string $path): self
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException('The font file could not be read.');
        }

        return new self($data);
    }

    /** The glyph of a code point; 0, the missing glyph, when the font has none. */
    public function glyph(int $codePoint): int
    {
        return $this->glyphs[$codePoint] ?? 0;
    }

    /** The advance of a glyph in thousandths of an em. */
    public function width(int $glyph): int
    {
        return (int) round(($this->advances[$glyph] ?? 0) * 1000 / $this->unitsPerEm);
    }

    /** The width of a text at a size, in points. */
    public function measure(string $text, float $size): float
    {
        $sum = 0;
        foreach (mb_str_split($text) as $character) {
            $sum += $this->width($this->glyph(mb_ord($character)));
        }

        return $sum * $size / 1000;
    }

    /** Scales a font unit to thousandths of an em. */
    public function scaled(int $units): int
    {
        return (int) round($units * 1000 / $this->unitsPerEm);
    }

    /**
     * The font with the outlines of the given glyphs only, and of the glyphs they are built from;
     * every other glyph keeps its number and is empty.
     *
     * @param  list<int>  $used
     */
    public function subset(array $used): string
    {
        $offsets = $this->offsets();
        $glyf = $this->tables['glyf'][0];
        // The missing glyph, 0, is always kept.
        $keep = [];
        $queue = [...$used, 0];
        while ($queue !== []) {
            $glyph = array_pop($queue);
            if ($glyph < 0 || $glyph >= $this->glyphCount || isset($keep[$glyph])) {
                continue;
            }
            $keep[$glyph] = true;
            [$start, $end] = [$offsets[$glyph], $offsets[$glyph + 1]];
            if ($end > $start && $this->s16($glyf + $start) < 0) {
                array_push($queue, ...$this->components($glyf + $start, $glyf + $end));
            }
        }
        $outlines = '';
        $positions = [];
        for ($glyph = 0; $glyph < $this->glyphCount; $glyph++) {
            $positions[] = strlen($outlines);
            if (isset($keep[$glyph]) && $offsets[$glyph + 1] > $offsets[$glyph]) {
                $outlines .= substr($this->data, $glyf + $offsets[$glyph], $offsets[$glyph + 1] - $offsets[$glyph]);
                $outlines .= str_repeat("\0", (4 - strlen($outlines) % 4) % 4);
            }
        }
        $positions[] = strlen($outlines);
        $loca = implode('', array_map(static fn (int $position): string => pack('N', $position), $positions));
        $tables = ['glyf' => $outlines, 'loca' => $loca];
        foreach (['hhea', 'maxp', 'hmtx', 'cvt ', 'fpgm', 'prep'] as $tag) {
            if (isset($this->tables[$tag])) {
                $tables[$tag] = substr($this->data, ...$this->tables[$tag]);
            }
        }
        // Long offsets in loca, and no checksum adjustment to keep.
        $head = substr($this->data, ...$this->tables['head']);
        $tables['head'] = substr_replace(substr_replace($head, "\0\0\0\0", 8, 4), pack('n', 1), 50, 2);

        return self::assemble($tables);
    }

    /** @param  array<string, string>  $tables */
    private static function assemble(array $tables): string
    {
        ksort($tables, SORT_STRING);
        $count = count($tables);
        $power = 2 ** (int) floor(log($count, 2));
        $header = pack('Nnnnn', 0x00010000, $count, $power * 16, (int) log($power, 2), $count * 16 - $power * 16);
        $offset = 12 + 16 * $count;
        $directory = '';
        $body = '';
        foreach ($tables as $tag => $content) {
            $padded = $content.str_repeat("\0", (4 - strlen($content) % 4) % 4);
            $directory .= $tag.pack('NNN', self::checksum($padded), $offset + strlen($body), strlen($content));
            $body .= $padded;
        }

        return $header.$directory.$body;
    }

    private static function checksum(string $padded): int
    {
        $sum = 0;
        $words = unpack('N*', $padded);
        foreach ($words === false ? [] : $words as $word) {
            $sum = ($sum + (is_int($word) ? $word : 0)) & 0xFFFFFFFF;
        }

        return $sum;
    }

    /** @return list<int> the glyph offsets in the glyf table, one more than glyphs */
    private function offsets(): array
    {
        $loca = $this->tables['loca'][0];
        $offsets = [];
        for ($glyph = 0; $glyph <= $this->glyphCount; $glyph++) {
            $offsets[] = $this->longOffsets ? $this->u32($loca + 4 * $glyph) : 2 * $this->u16($loca + 2 * $glyph);
        }

        return $offsets;
    }

    /** @return list<int> the glyphs a composite glyph is built from */
    private function components(int $start, int $end): array
    {
        $found = [];
        $at = $start + 10;
        do {
            $flags = $this->u16($at);
            $found[] = $this->u16($at + 2);
            $at += 4 + (($flags & 0x0001) !== 0 ? 4 : 2);
            $at += match (true) {
                ($flags & 0x0008) !== 0 => 2,
                ($flags & 0x0040) !== 0 => 4,
                ($flags & 0x0080) !== 0 => 8,
                default => 0,
            };
        } while (($flags & 0x0020) !== 0 && $at < $end);

        return $found;
    }

    private function readCmap(): void
    {
        $cmap = $this->tables['cmap'][0];
        $best = null;
        for ($i = 0, $count = $this->u16($cmap + 2); $i < $count; $i++) {
            $record = $cmap + 4 + 8 * $i;
            $platform = $this->u16($record);
            $encoding = $this->u16($record + 2);
            $table = $cmap + $this->u32($record + 4);
            $format = $this->u16($table);
            if ($platform === 3 && $encoding === 10 && $format === 12) {
                $best = $table;
                break;
            }
            if ($format === 4 && ($platform === 3 && $encoding === 1 || $platform === 0)) {
                $best ??= $table;
            }
        }
        if ($best === null) {
            throw new RuntimeException('The font has no Unicode character map.');
        }
        $this->u16($best) === 12 ? $this->format12($best) : $this->format4($best);
    }

    private function format4(int $table): void
    {
        $segments = intdiv($this->u16($table + 6), 2);
        $ends = $table + 14;
        $starts = $ends + 2 * $segments + 2;
        $deltas = $starts + 2 * $segments;
        $ranges = $deltas + 2 * $segments;
        for ($s = 0; $s < $segments; $s++) {
            $end = $this->u16($ends + 2 * $s);
            $start = $this->u16($starts + 2 * $s);
            $delta = $this->s16($deltas + 2 * $s);
            $range = $this->u16($ranges + 2 * $s);
            for ($c = $start; $c <= $end && $c !== 0xFFFF; $c++) {
                if ($range === 0) {
                    $glyph = ($c + $delta) & 0xFFFF;
                } else {
                    $glyph = $this->u16($ranges + 2 * $s + $range + 2 * ($c - $start));
                    $glyph = $glyph === 0 ? 0 : ($glyph + $delta) & 0xFFFF;
                }
                if ($glyph !== 0) {
                    $this->glyphs[$c] = $glyph;
                }
            }
        }
    }

    private function format12(int $table): void
    {
        for ($g = 0, $count = $this->u32($table + 12); $g < $count; $g++) {
            $group = $table + 16 + 12 * $g;
            $first = $this->u32($group);
            for ($c = $first, $last = $this->u32($group + 4), $glyph = $this->u32($group + 8); $c <= $last; $c++, $glyph++) {
                $this->glyphs[$c] = $glyph;
            }
        }
    }

    private function postScriptName(): string
    {
        $name = $this->tables['name'][0] ?? null;
        if ($name !== null) {
            $strings = $name + $this->u16($name + 4);
            for ($i = 0, $count = $this->u16($name + 2); $i < $count; $i++) {
                $record = $name + 6 + 12 * $i;
                if ($this->u16($record + 6) === 6) {
                    $raw = substr($this->data, $strings + $this->u16($record + 10), $this->u16($record + 8));
                    $text = $this->u16($record) === 1 ? $raw : mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE');
                    $clean = (string) preg_replace('/[^A-Za-z0-9-]/', '', $text);
                    if ($clean !== '') {
                        return $clean;
                    }
                }
            }
        }

        return 'Font';
    }

    private function u16(int $at): int
    {
        return (ord($this->data[$at] ?? "\0") << 8) | ord($this->data[$at + 1] ?? "\0");
    }

    private function s16(int $at): int
    {
        $value = $this->u16($at);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private function u32(int $at): int
    {
        return ($this->u16($at) << 16) | $this->u16($at + 2);
    }
}
