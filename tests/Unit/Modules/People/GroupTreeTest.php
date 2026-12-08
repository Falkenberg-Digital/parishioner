<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\People;

use App\Modules\People\Domain\GroupTree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(GroupTree::class)]
#[Requirement('FR-DIR-009')]
final class GroupTreeTest extends TestCase
{
    public function test_a_group_cannot_lie_under_itself_or_below_itself(): void
    {
        $parents = [1 => null, 2 => 1, 3 => 2, 4 => null];

        self::assertTrue(GroupTree::wouldCycle($parents, 1, 1));
        self::assertTrue(GroupTree::wouldCycle($parents, 1, 3));
        self::assertTrue(GroupTree::wouldCycle($parents, 2, 3));
        self::assertFalse(GroupTree::wouldCycle($parents, 3, 1));
        self::assertFalse(GroupTree::wouldCycle($parents, 1, 4));
        self::assertFalse(GroupTree::wouldCycle($parents, 1, null));
    }

    public function test_a_cycle_already_stored_does_not_loop(): void
    {
        self::assertTrue(GroupTree::wouldCycle([1 => 2, 2 => 1], 5, 1));
    }

    #[Requirement('FR-DIR-010')]
    public function test_groups_are_ordered_depth_first_siblings_by_order_then_id(): void
    {
        $ordered = GroupTree::ordered([
            5 => ['parent' => null, 'order' => 2],
            1 => ['parent' => null, 'order' => 1],
            2 => ['parent' => 1, 'order' => 1],
            3 => ['parent' => 1, 'order' => 0],
            4 => ['parent' => 3, 'order' => 0],
            7 => ['parent' => null, 'order' => 2],
            6 => ['parent' => 99, 'order' => 0],
        ]);

        self::assertSame([
            ['id' => 6, 'depth' => 0],
            ['id' => 1, 'depth' => 0],
            ['id' => 3, 'depth' => 1],
            ['id' => 4, 'depth' => 2],
            ['id' => 2, 'depth' => 1],
            ['id' => 5, 'depth' => 0],
            ['id' => 7, 'depth' => 0],
        ], $ordered);
        self::assertSame([], GroupTree::ordered([]));
    }
}
