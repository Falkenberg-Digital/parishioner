<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Domain\LinkageGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** How the linkages combine the rows of a definition (FR-LST-005, FR-LST-006, ADR-0077 item 3). */
#[CoversClass(LinkageGroups::class)]
#[CoversClass(Linkage::class)]
final class LinkageGroupsTest extends TestCase
{
    /** @return iterable<string, array{list<string>, string}> */
    public static function combinations(): iterable
    {
        yield 'no row' => [[], ''];
        yield 'one row' => [['and'], '0'];
        yield 'the linkage of the first row is ignored' => [['or'], '0'];
        yield 'a first row cannot join a row before it' => [['prioritised_or', 'and'], '(0 and 1)'];
        yield 'two rows' => [['and', 'or'], '(0 or 1)'];
        yield 'left to right, without precedence' => [['and', 'or', 'and'], '((0 or 1) and 2)'];
        yield 'and then or' => [['and', 'and', 'or'], '((0 and 1) or 2)'];
        yield 'the example of the decision' => [['and', 'or', 'prioritised_and', 'and'], '((0 or (1 and 2)) and 3)'];
        yield 'a group at the start' => [['and', 'prioritised_or', 'and'], '((0 or 1) and 2)'];
        yield 'a run is one group, row by row' => [['and', 'and', 'prioritised_or', 'prioritised_and', 'or'], '((0 and ((1 or 2) and 3)) or 4)'];
        yield 'two groups' => [['and', 'prioritised_and', 'or', 'prioritised_and'], '((0 and 1) or (2 and 3))'];
        yield 'an unknown linkage reads as and' => [['and', 'xor'], '(0 and 1)'];
    }

    /** @param list<string> $linkages */
    #[DataProvider('combinations')]
    #[Requirement('FR-LST-005')]
    #[Requirement('FR-LST-006')]
    public function test_prioritised_rows_join_the_row_before_them_and_the_rest_combines_left_to_right(array $linkages, string $expected): void
    {
        self::assertSame($expected, self::written(LinkageGroups::tree($linkages)));
    }

    public function test_the_linkages_are_those_of_the_enumeration(): void
    {
        self::assertSame(LinkageGroups::ALL, array_map(static fn (Linkage $linkage): string => $linkage->value, Linkage::cases()));
    }

    private static function written(mixed $node): string
    {
        if (! is_array($node)) {
            return is_int($node) ? (string) $node : '';
        }
        self::assertIsString($node[0] ?? null);

        return '('.self::written($node[1] ?? null)." {$node[0]} ".self::written($node[2] ?? null).')';
    }
}
