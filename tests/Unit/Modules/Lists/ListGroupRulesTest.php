<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\ListGroup;
use App\Modules\Lists\Contracts\ListGroupDefault;
use App\Modules\Lists\Contracts\ListGroupProblem;
use App\Modules\Lists\Contracts\ListGroups;
use App\Modules\Lists\Domain\ListGroupRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The names of list groups and the groups that ship (FR-ADM-020, FR-LST-025, ADR-0076 item 10). */
#[CoversClass(ListGroupRules::class)]
#[CoversClass(ListGroupProblem::class)]
#[CoversClass(ListGroup::class)]
final class ListGroupRulesTest extends TestCase
{
    #[Requirement('FR-ADM-020')]
    public function test_a_name_is_stored_trimmed_with_single_spaces(): void
    {
        self::assertSame('Youth work', ListGroupRules::name("  Youth \t work\n"));
        self::assertNull(ListGroupRules::name(" \t "));
        self::assertSame(str_repeat('ä', 100), ListGroupRules::name(str_repeat('ä', 100)));
        self::assertNull(ListGroupRules::name(str_repeat('ä', 101)));
        self::assertSame(ListGroups::NAME_LENGTH, ListGroupRules::NAME_LENGTH);
    }

    #[Requirement('FR-ADM-020')]
    public function test_a_name_is_taken_by_another_ignoring_case(): void
    {
        self::assertTrue(ListGroupRules::taken('ÄMTER', ['Chor', 'ämter']));
        self::assertTrue(ListGroupRules::taken('ämter', ['ÄMTER']));
        self::assertFalse(ListGroupRules::taken('Amt', ['Ämter', 'Amtszeit']));
        self::assertFalse(ListGroupRules::taken('Amt', []));
    }

    #[Requirement('FR-LST-025')]
    public function test_the_group_for_lists_without_a_group_ships_last(): void
    {
        $shipped = ListGroupDefault::cases();

        self::assertCount(20, $shipped);
        self::assertSame(ListGroupDefault::AllEntries, $shipped[0]);
        self::assertSame(ListGroupDefault::Other, $shipped[19]);
        self::assertSame('list_groups.problem.needed', ListGroupProblem::Needed->message());

        $group = new ListGroup(3, ListGroupDefault::Other, null, true);
        self::assertSame([3, ListGroupDefault::Other, null, true], [$group->id, $group->default, $group->name, $group->active]);
    }
}
