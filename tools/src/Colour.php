<?php

declare(strict_types=1);

namespace Tooling;

use RuntimeException;

/**
 * Colour values of the design tokens (ADR-0005, ADR-0029): `oklch()` to sRGB, and the WCAG 2.2
 * contrast ratio between two colours. Out-of-gamut values are clipped per channel.
 */
final class Colour
{
    /** @return array{int, int, int} sRGB, 0 to 255 per channel */
    public static function parse(string $value): array
    {
        $value = strtolower(trim($value));
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/', $value, $hex) === 1) {
            return [(int) hexdec($hex[1]), (int) hexdec($hex[2]), (int) hexdec($hex[3])];
        }
        if (preg_match('/^oklch\(\s*([\d.]+)(%?)\s+([\d.]+)\s+([\d.]+)(?:deg)?\s*(?:\/\s*[\d.]+%?\s*)?\)$/', $value, $m) !== 1) {
            throw new RuntimeException("'{$value}' is neither oklch(L C H) nor #rrggbb.");
        }

        return self::fromOklch((float) $m[1] / ($m[2] === '%' ? 100 : 1), (float) $m[3], (float) $m[4]);
    }

    /** @return array{int, int, int} */
    public static function fromOklch(float $lightness, float $chroma, float $hue): array
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));
        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
        $linear = [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
        $channel = static function (float $c): int {
            $c = max(0.0, min(1.0, $c));
            $encoded = $c <= 0.0031308 ? 12.92 * $c : 1.055 * $c ** (1 / 2.4) - 0.055;

            return (int) round($encoded * 255);
        };

        return [$channel($linear[0]), $channel($linear[1]), $channel($linear[2])];
    }

    /** @param array{int, int, int} $rgb */
    public static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
    }

    /**
     * WCAG 2.2 relative luminance.
     *
     * @param  array{int, int, int}  $rgb
     */
    public static function luminance(array $rgb): float
    {
        $linear = static function (int $channel): float {
            $c = $channel / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $linear($rgb[0]) + 0.7152 * $linear($rgb[1]) + 0.0722 * $linear($rgb[2]);
    }

    /**
     * WCAG 2.2 contrast ratio, 1 to 21.
     *
     * @param  array{int, int, int}  $a
     * @param  array{int, int, int}  $b
     */
    public static function contrast(array $a, array $b): float
    {
        $x = self::luminance($a);
        $y = self::luminance($b);

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
