<?php

declare(strict_types=1);

namespace App\Platform\Search;

/**
 * The one rule a free text is matched by (ADR-0082 item 3): the text is split into words, and a
 * record is found when every word begins a word of one of its texts, without regard to case.
 */
final class SearchWords
{
    /** More words than this are not searched for; the rest of a text is left out. */
    public const int LIMIT = 10;

    /**
     * The words of a text: runs of letters and digits, each once, at most `LIMIT`.
     *
     * @return list<string>
     */
    public static function of(string $text): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : array_slice(array_values(array_unique($words)), 0, self::LIMIT);
    }

    /**
     * Whether every word begins a word of one of the texts.
     *
     * @param  list<string>  $words  at least one, or nothing is found
     * @param  list<?string>  $texts
     */
    public static function found(array $words, array $texts): bool
    {
        if ($words === []) {
            return false;
        }
        foreach ($words as $word) {
            if (! self::begins($word, $texts)) {
                return false;
            }
        }

        return true;
    }

    /** @param  list<?string>  $texts */
    private static function begins(string $word, array $texts): bool
    {
        // A word begins where no letter and no digit stands before it.
        $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'/iu';
        foreach ($texts as $text) {
            if ($text !== null && preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
