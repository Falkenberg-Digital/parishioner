<?php

declare(strict_types=1);

namespace App\Platform\Localisation;

use Collator;
use Normalizer;

/**
 * How a person's name is written, sorted and found in the active locale (NFR-I18N-005, ADR-0043):
 * given name first, sorted by family name then given name with the locale's collation, and found when
 * the query differs only in case, accents or the German spellings ae, oe and ue.
 */
final class PersonNames
{
    /** "Given Family", for every shipped locale. */
    public static function display(string $given, string $family): string
    {
        return trim("{$given} {$family}");
    }

    /**
     * The items in name order for the locale; a tie keeps the given order.
     *
     * @template T
     *
     * @param  list<T>  $items
     * @param  callable(T): array{string, string}  $name  the given name and the family name of an item
     * @return list<T>
     */
    public static function sort(array $items, callable $name, string $locale): array
    {
        $collator = new Collator($locale);
        $keyed = [];
        foreach ($items as $position => $item) {
            [$given, $family] = $name($item);
            $keyed[] = [$family, $given, $position, $item];
        }
        usort($keyed, static function (array $a, array $b) use ($collator): int {
            foreach ([[$a[0], $b[0]], [$a[1], $b[1]]] as [$left, $right]) {
                $order = (int) $collator->compare($left, $right);
                if ($order !== 0) {
                    return $order;
                }
            }

            return $a[2] <=> $b[2];
        });

        return array_map(static fn (array $entry): mixed => $entry[3], $keyed);
    }

    /** Whether the query is part of the name once case, accents and umlaut spellings are set aside. */
    public static function matches(string $name, string $query): bool
    {
        $query = trim($query);
        if ($query === '') {
            return true;
        }
        foreach (self::folds($query) as $needle) {
            foreach (self::folds($name) as $haystack) {
                if (str_contains($haystack, $needle)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The text in lower case without marks, once with umlauts dropped to their vowel and once written
     * out as ae, oe and ue.
     *
     * @return list<string>
     */
    public static function folds(string $text): array
    {
        $lower = mb_strtolower(self::normalised($text, Normalizer::FORM_C));
        $spelled = strtr($lower, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue']);

        return array_values(array_unique([self::bare($lower), self::bare($spelled)]));
    }

    private static function bare(string $text): string
    {
        $bare = preg_replace('/\p{Mn}+/u', '', self::normalised($text, Normalizer::FORM_D));

        return strtr(is_string($bare) ? $bare : $text, ['ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', 'ø' => 'o', 'ł' => 'l', 'đ' => 'd']);
    }

    /** The text in the normal form, or as it is when it is not valid UTF-8. */
    private static function normalised(string $text, int $form): string
    {
        $normal = Normalizer::normalize($text, $form);

        return is_string($normal) ? $normal : $text;
    }
}
