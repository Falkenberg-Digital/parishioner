<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\Definitions;
use App\Modules\Lists\Application\Evaluation;
use App\Modules\Lists\Application\LocalTime;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\CriteriaValues;
use App\Modules\Lists\Domain\DateValue;
use App\Modules\Lists\Domain\DefinitionDocument;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Lists\Domain\LinkageGroups;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\ConditionText;
use Tests\Support\ListCompiling;
use Tests\Support\Requirement;

/**
 * List definitions as documents, their rules against the catalog, and the one evaluation (ADR-0077
 * items 1, 2, 5 and 10).
 */
#[CoversClass(Definitions::class)]
#[CoversClass(Evaluation::class)]
#[CoversClass(DefinitionProblem::class)]
#[CoversClass(ListDefinition::class)]
#[CoversClass(ListCriterion::class)]
#[UsesClass(DefinitionCompiler::class)]
#[UsesClass(LocalTime::class)]
#[UsesClass(Criterion::class)]
#[UsesClass(CriterionType::class)]
#[UsesClass(CriteriaDefaults::class)]
#[UsesClass(CriteriaValues::class)]
#[UsesClass(DateValue::class)]
#[UsesClass(DefinitionDocument::class)]
#[UsesClass(DefinitionRules::class)]
#[UsesClass(LinkageGroups::class)]
#[UsesClass(BookingCondition::class)]
#[UsesClass(BookingFact::class)]
#[UsesClass(BookingQuery::class)]
#[UsesClass(FactTest::class)]
#[UsesClass(RegionalPreferences::class)]
#[UsesClass(FrozenClock::class)]
#[UsesClass(AccountSummary::class)]
final class DefinitionsTest extends TestCase
{
    use ListCompiling;

    /** @param list<Criterion> $entries the catalog of the tenant */
    private function definitions(array $entries = []): Definitions
    {
        $catalog = self::createStub(CriteriaCatalog::class);
        $catalog->method('entries')->willReturn($entries);

        return new Definitions($catalog, $this->localTime());
    }

    /**
     * @param  list<DefinitionProblem>  $problems
     * @return list<string>
     */
    private static function written(array $problems): array
    {
        return array_map(static fn (DefinitionProblem $problem): string => ($problem->row ?? '-').' '.$problem->fault->value, $problems);
    }

    #[Requirement('FR-LST-081')]
    public function test_a_definition_is_written_as_a_document_and_read_back_equal(): void
    {
        $definitions = $this->definitions();
        $definition = new ListDefinition([BookingKind::Event, BookingKind::BlockedPeriod], [
            new ListCriterion('title', Operator::Contains, ['Chor']),
            new ListCriterion('role_assignment', Operator::ContainsAnyOf, [4, 7], Linkage::PrioritisedOr, 3),
            new ListCriterion('never_heard_of', Operator::IsEmpty, [], Linkage::Or),
        ]);

        $document = $definitions->write($definition);

        self::assertSame('{"version":1,"kinds":["event","blocked_period"],"criteria":[{"attribute":"title","operator":"contains","values":["Chor"],"linkage":"and"},{"attribute":"role_assignment","operator":"contains_any_of","values":[4,7],"linkage":"prioritised_or","role":3},{"attribute":"never_heard_of","operator":"is_empty","values":[],"linkage":"or"}]}', $document);
        self::assertEquals($definition, $definitions->read($document));
        self::assertEquals(new ListDefinition([]), $definitions->read($definitions->write(new ListDefinition([]))));
    }

    #[Requirement('FR-LST-081')]
    public function test_a_document_with_a_version_kind_operator_or_linkage_nobody_knows_is_not_read(): void
    {
        $definitions = $this->definitions();
        $row = '{"attribute":"title","operator":"contains","values":["a"],"linkage":"and"}';

        self::assertNotNull($definitions->read('{"version":1,"kinds":["event"],"criteria":['.$row.']}'));
        self::assertNull($definitions->read('{"version":2,"kinds":["event"],"criteria":['.$row.']}'));
        self::assertNull($definitions->read('not a document'));
        self::assertNull($definitions->read('{"version":1,"kinds":["party"],"criteria":[]}'));
        self::assertNull($definitions->read('{"version":1,"kinds":["event"],"criteria":['.str_replace('contains', 'sounds_like', $row).']}'));
        self::assertNull($definitions->read('{"version":1,"kinds":["event"],"criteria":['.str_replace('"and"', '"xor"', $row).']}'));
    }

    #[Requirement('FR-SRC-019')]
    #[Requirement('FR-SRC-020')]
    #[Requirement('FR-SRC-013')]
    public function test_a_definition_is_judged_by_what_the_platform_ships(): void
    {
        // The tenant's catalog is empty: it does not matter for a stored definition.
        $definitions = $this->definitions();

        self::assertSame([], $definitions->problems(new ListDefinition([BookingKind::Rental], [
            new ListCriterion('status', Operator::IsOneOf, ['planned']),
            new ListCriterion('start', Operator::Between, ['today', 'today+7']),
            new ListCriterion('full_text', Operator::Contains, ['Chor']),
        ])));
        self::assertSame(['- no_kind', '0 unknown_attribute', '1 operator', '2 operator', '3 value', '4 range'], self::written($definitions->problems(new ListDefinition([], [
            // It waits for its feature.
            new ListCriterion('has_image', Operator::IsTrue),
            new ListCriterion('status', Operator::Contains, ['a']),
            // The full text takes fewer operators than a text.
            new ListCriterion('full_text', Operator::Equals, ['Chor']),
            new ListCriterion('status', Operator::IsOneOf, ['postponed']),
            // Today is 31 December 2026 in Zurich.
            new ListCriterion('start', Operator::Between, ['today', '2026-12-30']),
        ]))));
    }

    #[Requirement('FR-LST-010')]
    #[Requirement('FR-SRC-012')]
    #[Requirement('FR-SRC-013')]
    public function test_to_be_saved_a_definition_names_what_the_tenant_offers_for_all_its_kinds(): void
    {
        $text = CriterionType::Text;
        $all = BookingKind::cases();
        $definitions = $this->definitions([
            new Criterion(1, 'title', $text, [Operator::Contains], $text->operators(), [BookingKind::Event, BookingKind::Rental], $all, 'texts', null, true),
            new Criterion(2, 'topic', $text, $text->operators(), $text->operators(), [BookingKind::Event], [BookingKind::Event], 'texts', null, false),
            new Criterion(3, 'short_title', $text, $text->operators(), $text->operators(), [BookingKind::Event], [BookingKind::Event], 'texts', null, true),
        ]);
        $definition = static fn (array $kinds, ListCriterion ...$rows): ListDefinition => new ListDefinition($kinds, array_values($rows));

        self::assertSame([], $definitions->problemsOfSaving($definition([BookingKind::Event, BookingKind::Rental], new ListCriterion('title', Operator::Contains, ['a']))));
        self::assertSame([], $definitions->problemsOfSaving($definition([BookingKind::Event], new ListCriterion('short_title', Operator::Equals, ['a']))));
        self::assertSame(['0 operator', '1 not_applicable', '2 unknown_attribute', '3 unknown_attribute', '4 unknown_attribute'], self::written($definitions->problemsOfSaving($definition(
            [BookingKind::Event, BookingKind::Rental],
            // The tenant narrowed the operators of the title.
            new ListCriterion('title', Operator::Equals, ['a']),
            // The short title is offered for events only.
            new ListCriterion('short_title', Operator::Equals, ['a']),
            // The tenant deactivated the topic.
            new ListCriterion('topic', Operator::Equals, ['a']),
            new ListCriterion('topic', Operator::IsEmpty),
            new ListCriterion('description', Operator::Equals, ['a']),
        ))));
        self::assertSame(['0 not_applicable'], self::written($definitions->problemsOfSaving($definition([BookingKind::BlockedPeriod], new ListCriterion('title', Operator::Contains, ['a'])))));
        // To be searched, one of the kinds is enough; the rest holds as for saving.
        self::assertSame(['0 operator', '2 unknown_attribute'], self::written($definitions->problemsOfSearching($definition(
            [BookingKind::Event, BookingKind::Rental],
            new ListCriterion('title', Operator::Equals, ['a']),
            new ListCriterion('short_title', Operator::Equals, ['a']),
            new ListCriterion('topic', Operator::IsEmpty),
        ))));
        self::assertSame(['0 not_applicable'], self::written($definitions->problemsOfSearching($definition([BookingKind::Rental], new ListCriterion('short_title', Operator::Equals, ['a'])))));
        // What is stored already keeps its meaning.
        self::assertSame([], $definitions->problems($definition([BookingKind::Event, BookingKind::Rental], new ListCriterion('title', Operator::Equals, ['a']), new ListCriterion('topic', Operator::Equals, ['a']))));
    }

    #[Requirement('FR-LST-002')]
    #[Requirement('FR-SRC-010')]
    public function test_a_count_and_a_page_ask_the_same_query(): void
    {
        $asked = [];
        $search = new class($asked) implements BookingSearch
        {
            /** @param list<string> $asked */
            public function __construct(private array &$asked) {}

            public function count(BookingQuery $query): int
            {
                $this->asked[] = 'count '.ConditionText::of($query->condition);

                return 2;
            }

            public function page(BookingQuery $query, int $offset, int $limit): array
            {
                $this->asked[] = "page {$offset} {$limit} ".ConditionText::of($query->condition);

                return [7, 9];
            }
        };
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search);
        $definition = new ListDefinition([BookingKind::Event], [new ListCriterion('status', Operator::IsOneOf, ['planned'])]);

        self::assertSame(2, $evaluation->count($definition));
        self::assertSame([7, 9], $evaluation->page($definition, 50, 25));
        self::assertSame(['count status is planned', 'page 50 25 status is planned'], $asked);
    }

    #[Requirement('FR-LST-029')]
    public function test_the_value_me_is_asked_as_the_person_who_reads(): void
    {
        $asked = [];
        $search = new class($asked) implements BookingSearch
        {
            /** @param list<string> $asked */
            public function __construct(private array &$asked) {}

            public function count(BookingQuery $query): int
            {
                $this->asked[] = ConditionText::of($query->condition);

                return 0;
            }

            public function page(BookingQuery $query, int $offset, int $limit): array
            {
                $this->asked[] = ConditionText::of($query->condition);

                return [];
            }
        };
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search);
        $mine = static fn (int|string ...$values): ListDefinition => new ListDefinition([BookingKind::Event], [
            new ListCriterion('title', Operator::IsNotEmpty),
            new ListCriterion('involved_persons', Operator::ContainsAnyOf, array_values($values), Linkage::Or),
        ]);

        $evaluation->count($mine('me', 4), 9);
        $evaluation->page($mine('me', 4), 0, 25, 9);
        // The reader named twice is asked once; without a reader the value is a person no booking names.
        $evaluation->count($mine(9, 'me'), 9);
        $evaluation->count($mine('me'));
        $evaluation->count($mine(4, 5), 9);

        self::assertSame([
            $this->text($mine(9, 4)),
            $this->text($mine(9, 4)),
            $this->text($mine(9)),
            $this->text($mine(0)),
            $this->text($mine(4, 5)),
        ], $asked);
        self::assertStringContainsString('9', $asked[0]);
        self::assertNotSame($asked[2], $asked[3]);
    }

    private function text(ListDefinition $definition): string
    {
        return ConditionText::of($this->compiler()->compile($definition)->condition);
    }

    #[Requirement('FR-SRC-020')]
    public function test_a_definition_with_a_problem_is_not_evaluated(): void
    {
        $search = self::createStub(BookingSearch::class);
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search);

        try {
            $evaluation->count(new ListDefinition([]));
            self::fail('A definition without a kind was counted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertSame('The list definition cannot be evaluated: no_kind in the definition.', $refusal->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('value in row 1.');
        $evaluation->page(new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::IsEmpty), new ListCriterion('status', Operator::IsOneOf, ['postponed'])]), 0, 50);
    }

    public function test_every_fault_has_its_name(): void
    {
        self::assertSame('range', (new DefinitionProblem(3, DefinitionFault::Range))->fault->value);
    }
}
