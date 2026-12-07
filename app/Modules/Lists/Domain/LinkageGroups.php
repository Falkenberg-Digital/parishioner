<?php

declare(strict_types=1);

namespace App\Modules\Lists\Domain;

/**
 * How the linkages combine the rows of a definition (ADR-0077 item 3): a row linked by a prioritised
 * value forms a priority group with the row before it; the groups and the single rows are then
 * combined from left to right, with no precedence between "and" and "or".
 *
 * @phpstan-type Node int|array{string, mixed, mixed}
 */
final class LinkageGroups
{
    public const string AND = 'and';

    public const string OR = 'or';

    public const string PRIORITISED_AND = 'prioritised_and';

    public const string PRIORITISED_OR = 'prioritised_or';

    public const array ALL = [self::AND, self::OR, self::PRIORITISED_AND, self::PRIORITISED_OR];

    /**
     * The tree over the rows: a row by its position, or "and" or "or" of two nodes. The linkage of the
     * first row is ignored.
     *
     * @param  list<string>  $linkages  one per row, in order
     * @return int|array{string, mixed, mixed}|null null without rows
     */
    public static function tree(array $linkages): int|array|null
    {
        $groups = [];
        foreach ($linkages as $row => $linkage) {
            $last = array_key_last($groups);
            if ($last !== null && ($linkage === self::PRIORITISED_AND || $linkage === self::PRIORITISED_OR)) {
                $groups[$last][1] = [$linkage === self::PRIORITISED_AND ? self::AND : self::OR, $groups[$last][1], $row];
            } else {
                $groups[] = [$linkage === self::OR ? self::OR : self::AND, $row];
            }
        }
        $tree = null;
        foreach ($groups as [$linkage, $group]) {
            $tree = $tree === null ? $group : [$linkage, $tree, $group];
        }

        return $tree;
    }
}
