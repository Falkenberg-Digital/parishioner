<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Domain;

/**
 * The values of the resource catalog as they are stored (ADR-0047): names and sites of 1 to 100
 * characters after trimming and joining runs of white space, room codes that begin with their
 * parish's short code, buffers in whole days, colours as `#rrggbb`, and optional reasons.
 */
final class ResourceRules
{
    /** Equal to the contract's limits, which the forms show. */
    public const int NAME_LENGTH = 100;

    public const int SHORT_CODE_LENGTH = 20;

    public const int BUFFER_DAYS = 365;

    public const int REASON_LENGTH = 200;

    /** A name or site as stored, or null when it is empty or too long. */
    public static function name(string $given): ?string
    {
        return self::text($given, self::NAME_LENGTH);
    }

    /**
     * A room code as stored: upper case, 2 to 20 letters, digits, dots or hyphens, the parish's
     * short code and at least one more character (ADR-0047 item 3); null when it breaks a rule.
     */
    public static function shortCode(string $given, string $parishCode): ?string
    {
        $code = strtoupper(trim($given));
        $valid = preg_match('/^[A-Z0-9.\-]{2,'.self::SHORT_CODE_LENGTH.'}$/', $code) === 1;

        return $valid && $parishCode !== '' && strlen($code) > strlen($parishCode) && str_starts_with($code, $parishCode) ? $code : null;
    }

    /** Whether a buffer of so many days is allowed (ADR-0047 item 4). */
    public static function buffer(int $days): bool
    {
        return $days >= 0 && $days <= self::BUFFER_DAYS;
    }

    /**
     * A colour as stored (ADR-0047 item 8): null for none, false when it is not `#rgb` or `#rrggbb`.
     */
    public static function colour(?string $given): string|false|null
    {
        $colour = strtolower(trim((string) $given));
        if ($colour === '') {
            return null;
        }
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $colour, $short) === 1) {
            return '#'.$short[1].$short[1].$short[2].$short[2].$short[3].$short[3];
        }

        return preg_match('/^#[0-9a-f]{6}$/', $colour) === 1 ? $colour : false;
    }

    /** A coupling's reason as stored (ADR-0047 item 7): null for none, false when it is too long. */
    public static function reason(?string $given): string|false|null
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $given));
        if ($reason === '') {
            return null;
        }

        return mb_strlen($reason) <= self::REASON_LENGTH ? $reason : false;
    }

    private static function text(string $given, int $length): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $given));

        return $text !== '' && mb_strlen($text) <= $length ? $text : null;
    }
}
