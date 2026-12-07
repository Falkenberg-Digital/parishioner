<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/** The name and the short description of a saved list as they are stored (ADR-0079 item 1). */
final class SavedListRules
{
    /** Equal to the contract's limits, which the form shows. */
    public const int NAME_LENGTH = 100;

    public const int DESCRIPTION_LENGTH = 200;

    /** The name trimmed, with runs of white space joined; null when it is empty or too long. */
    public static function name(string $given): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $given));

        return $name === '' || mb_strlen($name) > self::NAME_LENGTH ? null : $name;
    }

    /** The description trimmed, or null for none; false when it is too long. */
    public static function description(?string $given): string|false|null
    {
        $description = trim((string) preg_replace('/\s+/u', ' ', $given ?? ''));
        if ($description === '') {
            return null;
        }

        return mb_strlen($description) > self::DESCRIPTION_LENGTH ? false : $description;
    }

    /**
     * Whether a list already has the name, ignoring case.
     *
     * @param  list<string>  $others
     */
    public static function taken(string $name, array $others): bool
    {
        return in_array(mb_strtolower($name), array_map(mb_strtolower(...), $others), true);
    }

    /**
     * The wanted name when no list has it, otherwise with the first free number behind it; a name
     * that is empty or too long is shortened or replaced by the fallback first.
     *
     * @param  list<string>  $others
     */
    public static function free(string $wanted, string $fallback, array $others): string
    {
        $base = self::name(mb_substr(trim((string) preg_replace('/\s+/u', ' ', $wanted)), 0, self::NAME_LENGTH - 6)) ?? $fallback;
        $name = $base;
        for ($number = 2; self::taken($name, $others); $number++) {
            $name = "{$base} {$number}";
        }

        return $name;
    }
}
