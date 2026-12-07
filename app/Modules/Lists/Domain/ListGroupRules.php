<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/** The name of a list group as it is stored (ADR-0076 item 10). */
final class ListGroupRules
{
    /** Equal to the contract's limit, which the form shows. */
    public const int NAME_LENGTH = 100;

    /** The name trimmed, with runs of white space joined; null when it is empty or too long. */
    public static function name(string $given): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $given));

        return $name === '' || mb_strlen($name) > self::NAME_LENGTH ? null : $name;
    }

    /**
     * Whether another group already has the name, ignoring case.
     *
     * @param  list<string>  $others
     */
    public static function taken(string $name, array $others): bool
    {
        return in_array(mb_strtolower($name), array_map(mb_strtolower(...), $others), true);
    }
}
