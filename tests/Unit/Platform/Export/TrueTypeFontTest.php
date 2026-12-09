<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Export;

use App\Platform\Export\Pdf\TrueTypeFont;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\Requirement;

/**
 * The TrueType reader of the PDF writer (ADR-0103 item 3), on the font the exports embed and on
 * copies of it changed byte by byte: its metrics, the character maps it chooses from, both forms of
 * glyph offsets, and the subset it writes, read back table by table.
 */
#[CoversClass(TrueTypeFont::class)]
final class TrueTypeFontTest extends TestCase
{
    private static ?string $data = null;

    private static function data(): string
    {
        return self::$data ??= (string) file_get_contents(dirname(__DIR__, 4).'/resources/fonts/DejaVuSans.ttf');
    }

    private static function u16(string $data, int $at): int
    {
        return (ord($data[$at]) << 8) | ord($data[$at + 1]);
    }

    private static function u32(string $data, int $at): int
    {
        return (self::u16($data, $at) << 16) | self::u16($data, $at + 2);
    }

    /** @return array<string, array{int, int, int}> offset, length and directory entry by tag */
    private static function tables(string $data): array
    {
        $tables = [];
        for ($i = 0, $count = self::u16($data, 4); $i < $count; $i++) {
            $entry = 12 + 16 * $i;
            $tables[substr($data, $entry, 4)] = [self::u32($data, $entry + 8), self::u32($data, $entry + 12), $entry];
        }

        return $tables;
    }

    private static function patched(string $data, int $at, string $bytes): string
    {
        return substr_replace($data, $bytes, $at, strlen($bytes));
    }

    /** The font with the character map record of a platform and encoding given another encoding. */
    private static function withoutRecord(string $data, int $platform, int $encoding, int $platformInstead): string
    {
        $cmap = self::tables($data)['cmap'][0];
        for ($i = 0, $count = self::u16($data, $cmap + 2); $i < $count; $i++) {
            $record = $cmap + 4 + 8 * $i;
            if (self::u16($data, $record) === $platform && self::u16($data, $record + 2) === $encoding) {
                return self::patched($data, $record, pack('n', $platformInstead));
            }
        }
        self::fail('The font has no such record.');
    }

    private const array SAMPLE = ['A' => 36, 'Ä' => 134, '€' => 2948, 'ﬁ' => 5042, 'Ǻ' => 444, ' ' => 3, 'ÿ' => 193];

    #[Requirement('INT-EXP-001')]
    public function test_the_metrics_of_the_font(): void
    {
        $font = new TrueTypeFont(self::data());

        self::assertSame('DejaVuSans', $font->name);
        self::assertSame(2048, $font->unitsPerEm);
        self::assertSame(1901, $font->ascent);
        self::assertSame(-483, $font->descent);
        self::assertSame(1901, $font->capHeight, 'Version 1 of the OS/2 table has no cap height: the ascent stands in.');
        self::assertSame([-2090, -948, 3673, 2524], $font->box);
        foreach (self::SAMPLE as $character => $glyph) {
            self::assertSame($glyph, $font->glyph(mb_ord($character)), $character);
        }
        self::assertSame(5373, $font->glyph(0x10300), 'Beyond the basic plane, from the map of format 12.');
        self::assertSame(0, $font->glyph(0x1D400));
        self::assertSame(684, $font->width(36));
        self::assertSame(318, $font->width(3));
        self::assertSame(636, $font->width(2948));
        self::assertSame(0, $font->width(999999));
        self::assertSame(600, $font->width(0));
        self::assertSame(684 * 2 + 318, (int) round($font->measure('A A', 1000.0)));
        self::assertEqualsWithDelta(6.84 * 1.5, $font->measure('A', 15.0), 1e-9);
        self::assertSame(928, $font->scaled(1901));
        self::assertSame(-236, $font->scaled(-483));
        self::assertSame(0, $font->scaled(1));
        self::assertSame(1, $font->scaled(2), 'Rounded, not cut off.');
        self::assertSame(1, $font->scaled(3));
        self::assertSame(6.36, $font->measure('€', 10.0), 'Measured by character, not by byte.');
        $count = self::u16(self::data(), self::tables(self::data())['maxp'][0] + 4);
        self::assertSame(0, $font->width($count), 'No advance past the last glyph.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_the_cap_height_comes_from_an_os2_table_of_version_two(): void
    {
        $os2 = self::tables(self::data())['OS/2'][0];
        $data = self::patched(self::patched(self::data(), $os2, pack('n', 2)), $os2 + 88, pack('n', 1493));

        self::assertSame(1493, (new TrueTypeFont($data))->capHeight);
        self::assertSame(-1, (new TrueTypeFont(self::patched($data, $os2 + 88, pack('n', 0xFFFF))))->capHeight, 'A signed value.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_font_without_os2_and_name_tables_uses_the_ascent_and_a_plain_name(): void
    {
        $tables = self::tables(self::data());
        $data = self::patched(self::patched(self::data(), $tables['OS/2'][2], 'OS/X'), $tables['name'][2], 'namX');
        $font = new TrueTypeFont($data);

        self::assertSame(1901, $font->capHeight);
        self::assertSame('Font', $font->name);
        self::assertSame(36, $font->glyph(65));
    }

    /** @return iterable<string, array{string}> */
    public static function requiredTables(): iterable
    {
        foreach (['head', 'hhea', 'maxp', 'hmtx', 'loca', 'glyf', 'cmap'] as $tag) {
            yield $tag => [$tag];
        }
    }

    #[DataProvider('requiredTables')]
    #[Requirement('INT-EXP-001')]
    public function test_a_font_without_a_required_table_is_refused(string $tag): void
    {
        $data = self::patched(self::data(), self::tables(self::data())[$tag][2], 'zzzz');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The font lacks its '.$tag.' table.');
        new TrueTypeFont($data);
    }

    #[Requirement('INT-EXP-001')]
    public function test_what_is_no_truetype_font_is_refused_and_an_apple_one_is_read(): void
    {
        self::assertSame(36, (new TrueTypeFont(self::patched(self::data(), 0, 'true')))->glyph(65));
        try {
            new TrueTypeFont("\x00\x01\x00\x00".str_repeat("\0", 8));
            self::fail('An empty font of twelve bytes is read as far as its tables.');
        } catch (RuntimeException $e) {
            self::assertSame('The font lacks its head table.', $e->getMessage());
        }
        foreach (['', "\x00\x01\x00\x00".str_repeat("\0", 7), 'OTTO'.substr(self::data(), 4)] as $refused) {
            try {
                new TrueTypeFont($refused);
                self::fail('Refused: '.strlen($refused).' bytes.');
            } catch (RuntimeException $e) {
                self::assertSame('Not a TrueType font.', $e->getMessage());
            }
        }
        $this->expectExceptionMessage('The font file could not be read.');
        TrueTypeFont::file('/nonexistent/font.ttf');
    }

    #[Requirement('INT-EXP-001')]
    public function test_glyphs_past_the_horizontal_metrics_take_the_last_advance(): void
    {
        $hhea = self::tables(self::data())['hhea'][0];
        $font = new TrueTypeFont(self::patched(self::data(), $hhea + 34, pack('n', 40)));

        self::assertSame((new TrueTypeFont(self::data()))->width(38), $font->width(38));
        self::assertSame($font->width(39), $font->width(2948));
        self::assertNotSame((new TrueTypeFont(self::data()))->width(2948), $font->width(2948));
    }

    /** @return array<int, int> the glyph of every character of the basic plane */
    private static function basicPlane(TrueTypeFont $font): array
    {
        $map = [];
        for ($code = 0; $code <= 0xFFFF; $code++) {
            $map[$code] = $font->glyph($code);
        }

        return $map;
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_map_of_format_4_reads_as_the_full_map_on_the_basic_plane(): void
    {
        $full = self::basicPlane(new TrueTypeFont(self::data()));
        $bmp = self::withoutRecord(self::data(), 3, 10, 9);

        self::assertSame($full, self::basicPlane(new TrueTypeFont($bmp)));
        self::assertGreaterThan(3000, count(array_filter($full)));
    }

    #[Requirement('INT-EXP-001')]
    public function test_the_map_is_chosen_from_the_unicode_records(): void
    {
        // Without the full Unicode map the first map of format 4 serves, the basic plane only.
        $bmp = self::withoutRecord(self::data(), 3, 10, 9);
        foreach ([$bmp, self::withoutRecord($bmp, 0, 3, 9), self::withoutRecord(self::withoutRecord($bmp, 3, 1, 9), 0, 4, 9)] as $data) {
            $font = new TrueTypeFont($data);
            foreach (self::SAMPLE as $character => $glyph) {
                self::assertSame($glyph, $font->glyph(mb_ord($character)), $character);
            }
            self::assertSame(0, $font->glyph(0x10300));
            self::assertSame(0, $font->glyph(0xFFFF));
        }
        // A map of format 12 on platform 0, or a Macintosh map, is not taken.
        $this->expectExceptionMessage('The font has no Unicode character map.');
        new TrueTypeFont(self::withoutRecord(self::withoutRecord($bmp, 0, 3, 9), 3, 1, 9));
    }

    /**
     * The subset as tables, after checking its directory: the header's search values, the tables
     * in order of their tags, each at an offset of four with its checksum.
     *
     * @return array<string, string>
     */
    private static function read(string $subset): array
    {
        self::assertSame(0x00010000, self::u32($subset, 0));
        $count = self::u16($subset, 4);
        $power = 2 ** (int) floor(log($count, 2));
        self::assertSame([$power * 16, (int) log($power, 2), $count * 16 - $power * 16], [self::u16($subset, 6), self::u16($subset, 8), self::u16($subset, 10)]);
        $tables = [];
        $next = 12 + 16 * $count;
        foreach (self::tables($subset) as $tag => [$offset, $length]) {
            self::assertSame($next, $offset, "{$tag} follows the table before it.");
            $padded = substr($subset, $offset, (int) (ceil($length / 4) * 4));
            $sum = 0;
            foreach (unpack('N*', $padded) ?: [] as $word) {
                $sum = ($sum + (int) $word) & 0xFFFFFFFF;
            }
            self::assertSame($sum, self::u32($subset, self::tables($subset)[$tag][2] + 4), "The checksum of {$tag}.");
            $tables[$tag] = substr($subset, $offset, $length);
            $next = $offset + strlen($padded);
        }
        self::assertSame(strlen($subset), $next);
        $tags = array_keys($tables);
        $sorted = $tags;
        sort($sorted, SORT_STRING);
        self::assertSame($sorted, $tags);

        return $tables;
    }

    /** @return list<int> the length of each glyph's outline in a subset */
    private static function outlines(array $tables): array
    {
        $lengths = [];
        $loca = $tables['loca'];
        for ($glyph = 0; 4 * $glyph + 8 <= strlen($loca); $glyph++) {
            $lengths[] = self::u32($loca, 4 * $glyph + 4) - self::u32($loca, 4 * $glyph);
        }

        return $lengths;
    }

    #[Requirement('INT-EXP-001')]
    #[Requirement('INT-EXP-023')]
    public function test_a_subset_keeps_the_outlines_used_and_those_they_are_built_from(): void
    {
        $font = new TrueTypeFont(self::data());
        $original = self::tables(self::data());

        $count = self::u16(self::data(), $original['maxp'][0] + 4);
        $tables = self::read($font->subset([134, -1, 999999, $count, 36, 2948, $count - 1]));

        self::assertSame(['cvt ', 'fpgm', 'glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp', 'prep'], array_keys($tables));
        foreach (['hhea', 'maxp', 'hmtx', 'cvt ', 'fpgm', 'prep'] as $tag) {
            self::assertSame(substr(self::data(), $original[$tag][0], $original[$tag][1]), $tables[$tag], "{$tag} is copied.");
        }
        $head = substr(self::data(), $original['head'][0], $original['head'][1]);
        self::assertSame(substr($head, 0, 8)."\0\0\0\0".substr($head, 12, 38)."\x00\x01".substr($head, 52), $tables['head'], 'No checksum adjustment, long offsets.');
        $lengths = self::outlines($tables);
        self::assertCount(self::u16(self::data(), $original['maxp'][0] + 4), $lengths, 'Every glyph keeps its number.');
        $kept = array_keys(array_filter($lengths, static fn (int $length): bool => $length > 0));
        // Ä (134) is A (36) with a dieresis (glyph 5922); € (2948) is drawn of its own.
        self::assertSame([0, 36, 134, 2948, 5922, $count - 1], $kept, 'The last glyph too.');
        $loca = $original['loca'][0];
        $glyf = $original['glyf'][0];
        foreach ($kept as $glyph) {
            $start = self::u32(self::data(), $loca + 4 * $glyph);
            $length = self::u32(self::data(), $loca + 4 * $glyph + 4) - $start;
            self::assertSame($length + (4 - $length % 4) % 4, $lengths[$glyph], "Glyph {$glyph} padded to four bytes.");
            self::assertSame(substr(self::data(), $glyf + $start, $length), substr($tables['glyf'], self::u32($tables['loca'], 4 * $glyph), $length));
        }
        self::assertSame(array_sum($lengths), strlen($tables['glyf']));
        self::assertSame([0], array_keys(array_filter(self::outlines(self::read($font->subset([3]))), static fn (int $length): bool => $length > 0)), 'A space has no outline.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_short_glyph_offsets_are_read_as_long_ones(): void
    {
        $tables = self::tables(self::data());
        [$loca, $length] = $tables['loca'];
        $short = '';
        for ($at = 0; $at < $length; $at += 4) {
            $offset = self::u32(self::data(), $loca + $at);
            self::assertSame(0, $offset % 2);
            // Only the first glyphs lie within reach of short offsets; the rest are not used here.
            $short .= pack('n', ($offset / 2) & 0xFFFF);
        }
        $data = self::patched(self::patched(self::data(), $tables['head'][0] + 50, "\x00\x00"), $loca, $short);
        $head = $tables['head'][0];

        $expected = self::read((new TrueTypeFont(self::data()))->subset([36, 3]));
        $actual = self::read((new TrueTypeFont($data))->subset([36, 3]));

        self::assertSame($expected['glyf'], $actual['glyf']);
        self::assertSame($expected['loca'], $actual['loca']);
        self::assertSame(substr($actual['head'], 50, 2), "\x00\x01");
        self::assertSame(0, self::u16(substr($data, $head, 54), 50));
    }

    /** @return string the outline of a composite glyph of four parts, each with another form of its arguments and scale */
    private static function composite(): string
    {
        $part = static fn (int $flags, int $glyph, string $rest): string => pack('nn', $flags, $glyph).$rest;
        $filler = "\x0F\xAB";

        return pack('n', 0xFFFF).str_repeat($filler, 4)
            .$part(0x0020 | 0x0001 | 0x0008, 36, str_repeat($filler, 2).$filler)
            .$part(0x0020 | 0x0040, 37, $filler.str_repeat($filler, 2))
            .$part(0x0020 | 0x0080, 38, $filler.str_repeat($filler, 4))
            .$part(0x0000, 134, $filler)
            // What follows the last part is never read as one.
            .$part(0x0000, 39, $filler);
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_composite_glyph_keeps_every_part_whatever_form_its_arguments_take(): void
    {
        $tables = self::tables(self::data());
        $glyph = 35; // @, an outline long enough to hold the composite written over it.
        $start = self::u32(self::data(), $tables['loca'][0] + 4 * $glyph);
        $length = self::u32(self::data(), $tables['loca'][0] + 4 * $glyph + 4) - $start;
        $composite = self::composite();
        self::assertGreaterThan(strlen($composite), $length);
        $font = new TrueTypeFont(self::patched(self::data(), $tables['glyf'][0] + $start, $composite));

        $lengths = self::outlines(self::read($font->subset([$glyph])));

        self::assertSame([0, 35, 36, 37, 38, 134, 5922], array_keys(array_filter($lengths, static fn (int $length): bool => $length > 0)), 'Ä, the last part, brings its own parts.');
    }

    #[Requirement('INT-EXP-001')]
    public function test_a_subset_of_six_tables_states_its_search_values(): void
    {
        $tables = self::tables(self::data());
        $data = self::data();
        foreach (['cvt ', 'fpgm', 'prep'] as $tag) {
            $data = self::patched($data, $tables[$tag][2], strtoupper($tag));
        }

        $subset = self::read((new TrueTypeFont($data))->subset([36]));

        self::assertSame(['glyf', 'head', 'hhea', 'hmtx', 'loca', 'maxp'], array_keys($subset));
    }
}
