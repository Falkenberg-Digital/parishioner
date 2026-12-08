<?php

declare(strict_types=1);

namespace App\Modules\People\Domain;

/**
 * The hierarchy of person groups, without storage (FR-DIR-009, FR-DIR-012): a group has at most one
 * parent, is never its own ancestor, and lies in the parish of its parent.
 */
final class GroupTree
{
    /**
     * Whether putting `$group` under `$parent` would make the group its own ancestor.
     *
     * @param  array<int, int|null>  $parents  every group to its parent
     */
    public static function wouldCycle(array $parents, int $group, ?int $parent): bool
    {
        $seen = [];
        for ($current = $parent; $current !== null; $current = $parents[$current] ?? null) {
            if ($current === $group || isset($seen[$current])) {
                return true;
            }
            $seen[$current] = true;
        }

        return false;
    }

    /**
     * The groups in the order of the grouped view: each group followed by its children, siblings by
     * their order, then by identifier. A group whose parent is not among them starts a tree.
     *
     * @param  array<int, array{parent: int|null, order: int}>  $groups
     * @return list<array{id: int, depth: int}>
     */
    public static function ordered(array $groups): array
    {
        $children = [];
        foreach ($groups as $id => $group) {
            $parent = $group['parent'] !== null && isset($groups[$group['parent']]) ? $group['parent'] : 0;
            $children[$parent][] = $id;
        }
        foreach ($children as &$siblings) {
            usort($siblings, static fn (int $a, int $b): int => [$groups[$a]['order'], $a] <=> [$groups[$b]['order'], $b]);
        }
        unset($siblings);

        $ordered = [];
        $visit = static function (int $parent, int $depth) use (&$visit, &$ordered, $children): void {
            foreach ($children[$parent] ?? [] as $id) {
                $ordered[] = ['id' => $id, 'depth' => $depth];
                $visit($id, $depth + 1);
            }
        };
        $visit(0, 0);

        return $ordered;
    }
}
