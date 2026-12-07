<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\CriteriaProblem;
use App\Modules\Lists\Domain\CriteriaRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** What a tenant may change of an entry of the criteria catalog (FR-SRC-012, ADR-0076 item 4). */
#[CoversClass(CriteriaRules::class)]
#[CoversClass(CriteriaProblem::class)]
final class CriteriaRulesTest extends TestCase
{
    /** @return iterable<string, array{list<string>, list<string>, ?string}> */
    public static function choices(): iterable
    {
        yield 'as shipped' => [['is_one_of', 'is_none_of', 'is_empty', 'is_not_empty'], ['event', 'rental'], null];
        yield 'one operator, one kind' => [['is_none_of'], ['rental'], null];
        yield 'no operator' => [[], ['event'], 'no_operator'];
        yield 'an operator of another type' => [['is_one_of', 'contains'], ['event'], 'unknown_operator'];
        yield 'no kind' => [['is_one_of'], [], 'no_kind'];
        yield 'a kind without the attribute' => [['is_one_of'], ['rental', 'blocked_period'], 'unknown_kind'];
        yield 'the operators are checked first' => [[], [], 'no_operator'];
        yield 'an unknown operator before a missing kind' => [['nonsense'], [], 'unknown_operator'];
    }

    /**
     * @param  list<string>  $operators
     * @param  list<string>  $kinds
     */
    #[DataProvider('choices')]
    #[Requirement('FR-SRC-003')]
    #[Requirement('FR-SRC-012')]
    public function test_a_choice_stays_within_the_type_and_the_shipped_kinds(array $operators, array $kinds, ?string $problem): void
    {
        self::assertSame($problem, CriteriaRules::check(['is_one_of', 'is_none_of', 'is_empty', 'is_not_empty'], ['event', 'rental'], $operators, $kinds));
        // Every refusal of the rules is one the contract can name.
        self::assertTrue($problem === null || CriteriaProblem::tryFrom($problem) !== null);
    }

    #[Requirement('FR-SRC-012')]
    public function test_a_refusal_names_its_field_and_its_text(): void
    {
        self::assertSame('operators', CriteriaProblem::NoOperator->field());
        self::assertSame('operators', CriteriaProblem::UnknownOperator->field());
        self::assertSame('kinds', CriteriaProblem::NoKind->field());
        self::assertSame('kinds', CriteriaProblem::UnknownKind->field());
        self::assertSame('criteria.problem.no_kind', CriteriaProblem::NoKind->message());
    }

    #[Requirement('FR-SRC-012')]
    #[Requirement('FR-ADM-019')]
    public function test_an_entry_offers_the_stored_values_of_the_whole_set_in_its_order(): void
    {
        $whole = ['event', 'rental', 'blocked_period'];

        self::assertSame($whole, CriteriaRules::offered($whole, null));
        self::assertSame(['event', 'blocked_period'], CriteriaRules::offered($whole, ['blocked_period', 'event', 'nonsense']));
        // A stored choice of which nothing is left reads as shipped.
        self::assertSame(['event'], CriteriaRules::offered(['event'], ['rental']));
        self::assertSame(['event'], CriteriaRules::offered(['event'], []));
    }

    #[Requirement('FR-SRC-012')]
    public function test_a_choice_of_everything_is_stored_as_nothing(): void
    {
        self::assertNull(CriteriaRules::stored(['b', 'a'], ['a', 'b']));
        self::assertSame(['a'], CriteriaRules::stored(['a'], ['a', 'b']));
        self::assertSame(['a', 'b'], CriteriaRules::stored(['b', 'a', 'x'], ['a', 'b', 'c']));
    }
}
