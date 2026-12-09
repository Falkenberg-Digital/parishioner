<?php

declare(strict_types=1);

namespace App\Platform\Export\Pdf;

use InvalidArgumentException;

/**
 * A PDF 1.7 document of pages with text, lines and filled boxes (ADR-0103 item 3). Positions are in
 * points from the top left of the page. Text is written by glyph number in a regular and a bold
 * TrueType font, both embedded as subsets with a map back to Unicode, so any character the fonts
 * hold prints and can be copied.
 */
final class PdfDocument
{
    /** Page sizes in points, portrait. */
    public const array FORMATS = ['a4' => [595.28, 841.89], 'a3' => [841.89, 1190.55], 'a5' => [419.53, 595.28], 'letter' => [612.0, 792.0]];

    /** @var list<string> */
    private array $pages = [];

    private string $content = '';

    /** @var array<string, array<int, int>> code point by glyph, for each font in use */
    private array $used = ['R' => [], 'B' => []];

    public readonly float $width;

    public readonly float $height;

    public function __construct(
        string $format,
        bool $landscape,
        private readonly TrueTypeFont $regular,
        private readonly TrueTypeFont $bold,
        private readonly string $title = '',
    ) {
        $size = self::FORMATS[$format] ?? throw new InvalidArgumentException('Unknown page format.');
        [$this->width, $this->height] = $landscape ? [$size[1], $size[0]] : $size;
    }

    public function font(bool $bold = false): TrueTypeFont
    {
        return $bold ? $this->bold : $this->regular;
    }

    /** Starts a new page; what follows is drawn on it. */
    public function page(): void
    {
        $this->close();
        $this->content = '';
        $this->pages[] = '';
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /**
     * Writes a line of text with its baseline at y.
     *
     * @param  float  $gray  0 black to 1 white
     */
    public function text(float $x, float $y, string $text, float $size, bool $bold = false, float $gray = 0.0): void
    {
        if ($text === '') {
            return;
        }
        $key = $bold ? 'B' : 'R';
        $font = $this->font($bold);
        $hex = '';
        foreach (mb_str_split($text) as $character) {
            $code = mb_ord($character);
            $glyph = $font->glyph($code);
            $this->used[$key][$glyph] ??= $code;
            $hex .= sprintf('%04X', $glyph);
        }
        $this->content .= sprintf("BT %s g /F%s %s Tf %s %s Td <%s> Tj ET\n", self::n($gray), $key, self::n($size), self::n($x), self::n($this->height - $y), $hex);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.5, float $gray = 0.0): void
    {
        $this->content .= sprintf("%s G %s w %s %s m %s %s l S\n", self::n($gray), self::n($width), self::n($x1), self::n($this->height - $y1), self::n($x2), self::n($this->height - $y2));
    }

    /** A box filled with a gray, its top left at x and y. */
    public function box(float $x, float $y, float $width, float $height, float $gray): void
    {
        $this->content .= sprintf("%s g %s %s %s %s re f\n", self::n($gray), self::n($x), self::n($this->height - $y - $height), self::n($width), self::n($height));
    }

    /** A rectangle outline, its top left at x and y. */
    public function frame(float $x, float $y, float $width, float $height, float $line = 0.5, float $gray = 0.0): void
    {
        $this->content .= sprintf("%s G %s w %s %s %s %s re S\n", self::n($gray), self::n($line), self::n($x), self::n($this->height - $y - $height), self::n($width), self::n($height));
    }

    /** The complete file. */
    public function output(): string
    {
        $this->close();
        if ($this->pages === []) {
            $this->pages[] = '';
        }
        $objects = [];
        $add = static function (string $body) use (&$objects): int {
            $objects[] = $body;

            return count($objects);
        };
        $catalog = $add('');
        $tree = $add('');
        $fonts = [];
        foreach (['R' => $this->regular, 'B' => $this->bold] as $key => $font) {
            $fonts[$key] = $this->embed($add, $font, $this->used[$key]);
        }
        $resources = '<< /Font << /FR '.$fonts['R'].' 0 R /FB '.$fonts['B'].' 0 R >> >>';
        $kids = [];
        foreach ($this->pages as $stream) {
            $packed = (string) gzcompress($stream, 6);
            $contents = $add('<< /Length '.strlen($packed)." /Filter /FlateDecode >>\nstream\n".$packed."\nendstream");
            $kids[] = $add('<< /Type /Page /Parent '.$tree.' 0 R /MediaBox [0 0 '.self::n($this->width).' '.self::n($this->height).'] /Resources '.$resources.' /Contents '.$contents.' 0 R >>');
        }
        $objects[$catalog - 1] = '<< /Type /Catalog /Pages '.$tree.' 0 R >>';
        $objects[$tree - 1] = '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $id): string => $id.' 0 R', $kids)).'] /Count '.count($kids).' >>';
        $info = $add('<< /Title '.self::textString($this->title).' /Producer (Parishioner) >>');
        $file = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $positions = [];
        foreach ($objects as $index => $body) {
            $positions[] = strlen($file);
            $file .= ($index + 1)." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($file);
        $file .= 'xref'."\n".'0 '.(count($objects) + 1)."\n".'0000000000 65535 f '."\n";
        foreach ($positions as $position) {
            $file .= sprintf('%010d 00000 n ', $position)."\n";
        }

        return $file.'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root '.$catalog.' 0 R /Info '.$info.' 0 R >>'."\n".'startxref'."\n".$xref."\n".'%%EOF'."\n";
    }

    /**
     * @param  callable(string): int  $add
     * @param  array<int, int>  $used  code point by glyph
     */
    private function embed(callable $add, TrueTypeFont $font, array $used): int
    {
        ksort($used);
        $packed = (string) gzcompress($font->subset(array_keys($used)), 6);
        $file = $add('<< /Length '.strlen($packed).' /Filter /FlateDecode >>'."\nstream\n".$packed."\nendstream");
        $name = 'PARISH+'.$font->name;
        $box = array_map(static fn (int $value): string => (string) $font->scaled($value), $font->box);
        $descriptor = $add('<< /Type /FontDescriptor /FontName /'.$name.' /Flags 32 /FontBBox ['.implode(' ', $box).'] /ItalicAngle 0 /Ascent '.$font->scaled($font->ascent)
            .' /Descent '.$font->scaled($font->descent).' /CapHeight '.$font->scaled($font->capHeight).' /StemV 80 /FontFile2 '.$file.' 0 R >>');
        $widths = '';
        foreach ($used as $glyph => $ignored) {
            $widths .= $glyph.' ['.$font->width($glyph).'] ';
        }
        $cid = $add('<< /Type /Font /Subtype /CIDFontType2 /BaseFont /'.$name.' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor '
            .$descriptor.' 0 R /DW '.$font->width(0).' /W ['.trim($widths).'] /CIDToGIDMap /Identity >>');
        $map = self::unicodeMap($used);
        $unicode = $add('<< /Length '.strlen($map)." >>\nstream\n".$map."\nendstream");

        return $add('<< /Type /Font /Subtype /Type0 /BaseFont /'.$name.' /Encoding /Identity-H /DescendantFonts ['.$cid.' 0 R] /ToUnicode '.$unicode.' 0 R >>');
    }

    /** @param  array<int, int>  $used  code point by glyph */
    private static function unicodeMap(array $used): string
    {
        $lines = [];
        foreach ($used as $glyph => $code) {
            $lines[] = sprintf('<%04X> <%s>', $glyph, strtoupper(bin2hex(mb_convert_encoding(mb_chr($code), 'UTF-16BE', 'UTF-8'))));
        }
        $chunks = '';
        foreach (array_chunk($lines, 100) as $chunk) {
            $chunks .= count($chunk)." beginbfchar\n".implode("\n", $chunk)."\nendbfchar\n";
        }

        return "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
            ."/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n".$chunks
            ."endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
    }

    private static function textString(string $text): string
    {
        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'))).'>';
    }

    private function close(): void
    {
        if ($this->pages !== []) {
            array_pop($this->pages);
            $this->pages[] = $this->content;
        }
    }

    private static function n(float $value): string
    {
        $text = rtrim(rtrim(sprintf('%.2F', $value), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
