<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Lists\Application\AttributeValues;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\Definitions;
use App\Modules\Lists\Application\Evaluation;
use App\Modules\Lists\Application\FullTextCondition;
use App\Modules\Lists\Application\LocalTime;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\DefinitionProblem;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\ListTally;
use App\Modules\Lists\Contracts\ListView;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\CriteriaValues;
use App\Modules\Lists\Domain\DateValue;
use App\Modules\Lists\Domain\DefinitionDocument;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Lists\Domain\LinkageGroups;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\People\Contracts\AbsenceEntry;
use App\Modules\People\Contracts\Absences;
use App\Modules\People\Contracts\StaffGroup;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingOrder;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use App\Modules\Scheduling\Contracts\BookingTally;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\ConditionText;
use Tests\Support\ListCompiling;
use Tests\Support\NoTally;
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
#[UsesClass(PresentationRules::class)]
#[UsesClass(BookingOrder::class)]
#[UsesClass(AttributeValues::class)]
#[UsesClass(ListTally::class)]
#[UsesClass(BookingTally::class)]
#[CoversClass(ListColumn::class)]
#[CoversClass(ListSort::class)]
#[CoversClass(ListView::class)]
#[UsesClass(BookingCondition::class)]
#[UsesClass(BookingFact::class)]
#[UsesClass(BookingQuery::class)]
#[UsesClass(FactTest::class)]
#[UsesClass(RegionalPreferences::class)]
#[UsesClass(FrozenClock::class)]
#[UsesClass(AccountSummary::class)]
#[UsesClass(FullTextCondition::class)]
#[UsesClass(AbsenceEntry::class)]
#[UsesClass(StaffGroup::class)]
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

        self::assertSame('{"version":1,"kinds":["event","blocked_period"],"criteria":[{"attribute":"title","operator":"contains","values":["Chor"],"linkage":"and"},{"attribute":"role_assignment","operator":"contains_any_of","values":[4,7],"linkage":"prioritised_or","role":3},{"attribute":"never_heard_of","operator":"is_empty","values":[],"linkage":"or"}],"columns":[{"attribute":"start"},{"attribute":"title"},{"attribute":"booking_kind"},{"attribute":"status"},{"attribute":"rooms"},{"attribute":"parishes"}],"sort":[{"attribute":"start","direction":"asc"}],"colour":"default"}', $document);
        self::assertEquals($definition, $definitions->read($document));
        self::assertEquals(new ListDefinition([]), $definitions->read($definitions->write(new ListDefinition([]))));
        // A document written before columns existed reads with the default ones (ADR-0080 item 1).
        self::assertEquals(new ListDefinition([BookingKind::Rental]), $definitions->read('{"version":1,"kinds":["rental"],"criteria":[]}'));
        $shown = new ListDefinition([BookingKind::Event], [], [new ListColumn('title', 'Anlass', 'wide'), new ListColumn('rooms')], [new ListSort('rooms', true), new ListSort('start')], 'status');
        self::assertStringEndsWith('"columns":[{"attribute":"title","label":"Anlass","width":"wide"},{"attribute":"rooms"}],"sort":[{"attribute":"rooms","direction":"desc"},{"attribute":"start","direction":"asc"}],"colour":"status"}', $definitions->write($shown));
        self::assertEquals($shown, $definitions->read($definitions->write($shown)));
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
        // The columns are among what this tenant offers.
        $definition = static fn (array $kinds, ListCriterion ...$rows): ListDefinition => new ListDefinition($kinds, array_values($rows), [new ListColumn('title')]);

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
            use NoTally;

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
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search, $this->values($search), self::createStub(Absences::class), self::accountsOfTwo());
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
            use NoTally;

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
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search, $this->values($search), self::createStub(Absences::class), self::accountsOfTwo());
        $mine = static fn (int|string ...$values): ListDefinition => new ListDefinition([BookingKind::Event], [
            new ListCriterion('title', Operator::IsNotEmpty),
            new ListCriterion('involved_persons', Operator::ContainsAnyOf, array_values($values), Linkage::Or),
        ]);

        $evaluation->count($mine('me', 4), new ListView(9));
        $evaluation->page($mine('me', 4), 0, 25, new ListView(9));
        // The reader named twice is asked once; without a reader the value is a person no booking names.
        $evaluation->count($mine(9, 'me'), new ListView(9));
        $evaluation->count($mine('me'));
        $evaluation->count($mine(4, 5), new ListView(9));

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

    #[Requirement('FR-LST-046')]
    #[Requirement('FR-LST-047')]
    #[Requirement('FR-LST-048')]
    #[Requirement('FR-LST-049')]
    #[Requirement('FR-LST-014')]
    #[Requirement('FR-LST-043')]
    public function test_a_view_narrows_the_definition_by_and_and_orders_it_for_a_count_and_a_page_alike(): void
    {
        $asked = [];
        $search = new class($asked) implements BookingSearch
        {
            use NoTally;

            /** @param list<array{string, list<BookingOrder>}> $asked */
            public function __construct(private array &$asked) {}

            public function count(BookingQuery $query): int
            {
                $this->asked[] = [ConditionText::of($query->condition), $query->order];

                return 0;
            }

            public function page(BookingQuery $query, int $offset, int $limit): array
            {
                $this->asked[] = [ConditionText::of($query->condition), $query->order];

                return [];
            }
        };
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search, $this->values($search), self::createStub(Absences::class), self::accountsOfTwo());
        $kinds = [BookingKind::Event, BookingKind::Rental];
        $row = new ListCriterion('title', Operator::IsNotEmpty);
        $definition = new ListDefinition($kinds, [$row], null, [new ListSort('status', true), new ListSort('title')]);
        $narrowed = fn (ListCriterion ...$rows): string => ConditionText::of(BookingCondition::all(
            $this->compiler()->compile(new ListDefinition($kinds, [$row]))->condition,
            $this->compiler()->compile(new ListDefinition($kinds, array_values($rows)))->condition,
        ));

        // Without a view nothing is narrowed and the order is the definition's.
        $evaluation->count($definition);
        self::assertSame($this->text(new ListDefinition($kinds, [$row])), $asked[0][0]);
        self::assertEquals([new BookingOrder(BookingFact::Status, true, ['planned', 'confirmed', 'cancelled']), new BookingOrder(BookingFact::Title)], $asked[0][1]);

        // Today is 31 December 2026: what ended before today is left out.
        $evaluation->count($definition, new ListView(past: false));
        self::assertSame($narrowed(new ListCriterion('end', Operator::After, ['2026-12-30'])), $asked[1][0]);

        $view = new ListView(9, [new ListSort('rooms', true), new ListSort('created_by')], ['rooms' => [3, 1], 'created_by' => [22, 99, 21]], false, 'Chor Orgel', 4, '2027-01-01', '2027-01-31');
        $evaluation->count($definition, $view);
        $evaluation->page($definition, 0, 25, $view);
        self::assertSame($narrowed(
            new ListCriterion('end', Operator::After, ['2026-12-30']),
            new ListCriterion('full_text', Operator::Contains, ['Chor Orgel']),
            new ListCriterion('parishes', Operator::ContainsAnyOf, [4]),
            new ListCriterion('start', Operator::Between, ['2027-01-01', '2027-01-31']),
        ), $asked[2][0]);
        self::assertSame($asked[2][0], $asked[3][0]);
        // A booking records an account: the persons are ranked as their accounts.
        self::assertEquals([new BookingOrder(BookingFact::Rooms, true, [3, 1]), new BookingOrder(BookingFact::CreatedBy, false, [6, 5])], $asked[2][1]);
        self::assertEquals($asked[2][1], $asked[3][1]);

        // One end of the period alone, and a text without a word narrows nothing.
        $evaluation->count($definition, new ListView(from: '2027-03-01', text: ' - '));
        self::assertSame($narrowed(new ListCriterion('start', Operator::After, ['2027-02-28'])), $asked[4][0]);
        $evaluation->count($definition, new ListView(until: '2027-02-28'));
        self::assertSame($narrowed(new ListCriterion('start', Operator::Before, ['2027-03-01'])), $asked[5][0]);
        $evaluation->count($definition, new ListView(text: ''));
        self::assertSame($asked[0][0], $asked[6][0]);
    }

    #[Requirement('FR-LST-043')]
    public function test_a_view_that_cannot_be_evaluated_is_refused(): void
    {
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), self::createStub(BookingSearch::class), $this->values(self::createStub(BookingSearch::class)), self::createStub(Absences::class), self::accountsOfTwo());
        $definition = new ListDefinition([BookingKind::Event]);

        try {
            $evaluation->count($definition, new ListView(sort: [new ListSort('involved_persons')]));
            self::fail('A list was ordered by the persons involved.');
        } catch (InvalidArgumentException $refusal) {
            self::assertSame('Bookings cannot be ordered by involved_persons.', $refusal->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('value in row 0.');
        $evaluation->count($definition, new ListView(from: 'soon'));
    }

    #[Requirement('FR-LST-012')]
    public function test_the_columns_are_named_with_whether_bookings_can_be_ordered_by_them(): void
    {
        $columns = $this->definitions()->columns();

        // The columns of the registration module only with it (FR-REG-005 criterion 3).
        self::assertSame(array_values(array_diff(PresentationRules::columns(), ['registration_deadline', 'registration_person'])), array_keys($columns));
        self::assertTrue($columns['start']);
        self::assertTrue($columns['rooms']);
        self::assertFalse($columns['involved_persons']);
        self::assertFalse($columns['role_assignment']);
        self::assertFalse($columns['weekday_of_start']);
    }

    #[Requirement('FR-LST-013')]
    #[Requirement('FR-LST-016')]
    public function test_the_columns_the_order_and_the_colour_rule_are_judged_with_the_definition(): void
    {
        $text = CriterionType::Text;
        $definitions = $this->definitions([new Criterion(1, 'title', $text, $text->operators(), $text->operators(), BookingKind::cases(), BookingKind::cases(), 'texts', null, true)]);
        $shown = static fn (?array $columns = null, ?array $sort = null, string $colour = 'default'): ListDefinition => new ListDefinition([BookingKind::Event], [], $columns, $sort, $colour);

        // A stored list keeps a column the tenant no longer offers; saving one is refused.
        self::assertSame([], $definitions->problems($shown()));
        self::assertSame([], $definitions->problemsOfSearching($shown()));
        self::assertSame(['- unknown_column'], self::written($definitions->problemsOfSaving($shown())));
        self::assertSame([], $definitions->problemsOfSaving($shown([new ListColumn('title')])));
        foreach (['problems', 'problemsOfSearching', 'problemsOfSaving'] as $judge) {
            self::assertSame(['- no_column', '- no_sort', '- unknown_colour'], self::written($definitions->{$judge}($shown([], [], 'title'))), $judge);
            self::assertSame(['- too_many_columns', '- column_label', '- column_width', '- too_many_sorts', '- unknown_sort'], self::written($definitions->{$judge}($shown(
                [new ListColumn('title', ' ', 'huge'), ...array_fill(0, 20, new ListColumn('title'))],
                [new ListSort('title'), new ListSort('start'), new ListSort('end'), new ListSort('involved_persons')],
            ))), $judge);
        }
        // The problems of the presentation stand before those of the rows.
        self::assertSame(['- no_sort', '0 unknown_attribute'], self::written($definitions->problems(new ListDefinition([BookingKind::Event], [new ListCriterion('nothing', Operator::IsEmpty)], null, []))));
    }

    private function text(ListDefinition $definition): string
    {
        return ConditionText::of($this->compiler()->compile($definition)->condition);
    }

    #[Requirement('FR-ABS-015')]
    #[Requirement('FR-ABS-024')]
    public function test_the_absences_a_criterion_reads_are_those_the_account_of_the_reader_may_read(): void
    {
        $asked = [];
        $search = new class($asked) implements BookingSearch
        {
            use NoTally;

            /** @param list<string> $asked */
            public function __construct(private array &$asked) {}

            public function count(BookingQuery $query): int
            {
                $this->asked[] = ConditionText::of($query->condition);

                return 0;
            }

            public function page(BookingQuery $query, int $offset, int $limit): array
            {
                return [];
            }
        };
        $absences = new class implements Absences
        {
            public function groups(int $account): array
            {
                return $account === 5 ? [new StaffGroup(3, 'Office'), new StaffGroup(4, 'Sacristans')] : [];
            }

            public function groupsOf(int $person): array
            {
                return [];
            }

            public function during(array $groups, string $first, string $last, int $account): array
            {
                // One absence in two groups' rows and another on the same days.
                return $groups === [3, 4] && $account === 5 && $first <= '2027-01-04' && $last >= '2027-01-05' ? [
                    new AbsenceEntry(1, 3, 30, 'Rita', 'Holiday', '2027-01-04', '2027-01-05'),
                    new AbsenceEntry(1, 4, 30, 'Rita', 'Holiday', '2027-01-04', '2027-01-05'),
                    new AbsenceEntry(2, 3, 21, 'Anna', 'Course', '2027-01-04', '2027-01-05'),
                ] : [];
            }
        };
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search, $this->values($search), $absences, self::accountsOfTwo());
        $definition = new ListDefinition([BookingKind::Event], [new ListCriterion('assigned_person_absent', Operator::IsTrue)]);

        $evaluation->count($definition, new ListView(21));
        $evaluation->count($definition, new ListView(22));
        $evaluation->count($definition);

        self::assertSame([
            ConditionText::of($this->compiler()->compile($definition, [['persons' => [30, 21], 'first' => '2027-01-04', 'last' => '2027-01-05']])->condition),
            'any()',
            'any()',
        ], $asked);
    }

    #[Requirement('FR-SRC-020')]
    public function test_a_definition_with_a_problem_is_not_evaluated(): void
    {
        $search = self::createStub(BookingSearch::class);
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search, $this->values($search), self::createStub(Absences::class), self::accountsOfTwo());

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

    #[Requirement('FR-LST-054')]
    #[Requirement('FR-LST-017')]
    public function test_a_statistic_counts_the_narrowed_query_and_values_are_read_for_the_bookings_asked(): void
    {
        $asked = [];
        $search = self::createStub(BookingSearch::class);
        $search->method('tally')->willReturnCallback(static function (BookingQuery $query, array $facts) use (&$asked): array {
            $asked[] = ConditionText::of($query->condition);

            return [new BookingTally('planned', 2, 2)];
        });
        $search->method('values')->willReturn([7 => ['planned']]);
        $evaluation = new Evaluation($this->definitions(), $this->compiler(), $search, $this->values($search), self::createStub(Absences::class), self::accountsOfTwo());
        $definition = new ListDefinition([BookingKind::Event], [new ListCriterion('title', Operator::IsNotEmpty)]);

        self::assertEquals([new ListTally('planned', 2, 2)], $evaluation->statistic($definition, 'status'));
        self::assertEquals([new ListTally('planned', 2, 2)], $evaluation->statistic($definition, 'status', new ListView(parish: 3)));
        // The view narrows the statistic as it narrows the result (FR-LST-054 criterion 3).
        self::assertSame($this->text($definition), $asked[0]);
        self::assertStringContainsString('parishes is 3', $asked[1]);
        self::assertSame([7 => ['planned']], $evaluation->values('status', [7, 8]));
    }

    public function test_every_fault_has_its_name(): void
    {
        self::assertSame('range', (new DefinitionProblem(3, DefinitionFault::Range))->fault->value);
    }
}
