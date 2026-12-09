<?php

declare(strict_types=1);

namespace App\Platform\Export;

use DateTimeImmutable;
use DateTimeZone;
use Normalizer;

/**
 * The name of an exported file (INT-EXP-022, ADR-0103 item 8):
 * `{name}_{kind}_{period}_{YYYYMMDD-HHmm}.{extension}`, in the tenant's time zone, with letters
 * reduced to ASCII and any other character a hyphen. It holds no identifier.
 */
final class ExportFileName
{
    private const int PART_LENGTH = 60;

    public static function of(string $name, string $kind, ?string $period, DateTimeImmutable $at, string $timeZone, string $extension): string
    {
        $parts = [self::part($name), self::part($kind)];
        if ($period !== null && self::part($period) !== '') {
            $parts[] = self::part($period);
        }
        $parts[] = $at->setTimezone(new DateTimeZone($timeZone))->format('Ymd-Hi');

        return implode('_', array_filter($parts, static fn (string $part): bool => $part !== '')).'.'.$extension;
    }

    /** A part of a name: ASCII letters, digits and single hyphens. */
    public static function part(string $text): string
    {
        $decomposed = Normalizer::normalize(strtr($text, ['ß' => 'ss', 'Æ' => 'AE', 'æ' => 'ae', 'Ø' => 'O', 'ø' => 'o', 'Œ' => 'OE', 'œ' => 'oe', 'Đ' => 'D', 'đ' => 'd', 'Ł' => 'L', 'ł' => 'l']), Normalizer::FORM_D);
        $plain = (string) preg_replace('/\p{Mn}+/u', '', is_string($decomposed) ? $decomposed : $text);
        $hyphenated = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $plain), '-');

        return rtrim(substr($hyphenated, 0, self::PART_LENGTH), '-');
    }
}
