<?php

declare(strict_types=1);

namespace Tests\Property\Modules\Lists;

use App\Modules\Accounts\Contracts\AccountSummary;
use App\Modules\Accounts\Contracts\CalendarDay;
use App\Modules\Lists\Application\DefinitionCompiler;
use App\Modules\Lists\Application\Definitions;
use App\Modules\Lists\Application\FullTextCondition;
use App\Modules\Lists\Application\LocalTime;
use App\Modules\Lists\Contracts\CriteriaCatalog;
use App\Modules\Lists\Contracts\CriterionType;
use App\Modules\Lists\Contracts\Linkage;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Contracts\Operator;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\CriteriaValues;
use App\Modules\Lists\Domain\DateValue;
use App\Modules\Lists\Domain\DefinitionDocument;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Lists\Domain\LinkageGroups;
use App\Modules\Lists\Domain\PresentationRules;
use App\Modules\Scheduling\Contracts\BookingCondition;
use App\Modules\Scheduling\Contracts\BookingFact;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\FactTest;
use App\Platform\Localisation\RegionalPreferences;
use App\Platform\Time\FrozenClock;
use Eris\Generators;
use Eris\TestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\ListCompiling;
use Tests\Support\PropertyRuns;
use Tests\Support\Requirement;

/**
 * The property tests "List definitions" of the guardrails (ADR-0077 items 2 and 5): a definition
 * written and read back is equal, and every combination of criteria the rules accept compiles into a
 * query whose tests fit their facts.
 */
#[CoversClass(Definitions::class)]
#[CoversClass(DefinitionCompiler::class)]
#[CoversClass(DefinitionDocument::class)]
#[CoversClass(DefinitionRules::class)]
#[CoversClass(LinkageGroups::class)]
#[CoversClass(DateValue::class)]
#[CoversClass(CriteriaValues::class)]
#[CoversClass(CriteriaDefaults::class)]
#[CoversClass(LocalTime::class)]
#[CoversClass(ListDefinition::class)]
#[CoversClass(ListCriterion::class)]
#[CoversClass(ListColumn::class)]
#[CoversClass(ListSort::class)]
#[CoversClass(PresentationRules::class)]
#[CoversClass(CriterionType::class)]
#[CoversClass(BookingCondition::class)]
#[CoversClass(BookingFact::class)]
#[CoversClass(BookingQuery::class)]
#[CoversClass(FactTest::class)]
#[CoversClass(RegionalPreferences::class)]
#[CoversClass(FrozenClock::class)]
#[CoversClass(AccountSummary::class)]
#[CoversClass(CalendarDay::class)]
#[UsesClass(FullTextCondition::class)]
final class ListDefinitionPropertyTest extends TestCase
{
    use ListCompiling;
    use TestTrait;

    private const array DATES = ['2026-12-24', '2027-03-28', '2027-03-28T02:30', '2027-10-31T02:30', 'today', 'today-400', 'today+36600', '2028-02-29T23:59'];

    private const array TEXTS = ['Chor', ' a ', 'Übung 7', '50%', '_', "it's", '\\', 'a.b*c', '«»x'];

    /**
     * One row from numbers: an attribute of the shipped catalog, one of its operators, and values of
     * its type in the number the operator takes.
     *
     * @param  list<int>  $numbers  at least six
     */
    private static function criterion(array $numbers): ListCriterion
    {
        $shipped = CriteriaDefaults::shipped();
        $name = array_keys($shipped)[$numbers[0] % count($shipped)];
        $type = CriterionType::from($shipped[$name]['type']);
        $operators = $shipped[$name]['operators'] === null ? $type->operators() : array_map(Operator::from(...), $shipped[$name]['operators']);
        $operator = $operators[$numbers[1] % count($operators)];
        $count = match (true) {
            in_array($operator, [Operator::IsEmpty, Operator::IsNotEmpty, Operator::IsTrue, Operator::IsFalse], true) => 0,
            in_array($operator, [Operator::IsOneOf, Operator::IsNoneOf, Operator::ContainsAnyOf, Operator::ContainsAllOf, Operator::ContainsNoneOf], true) => 1 + $numbers[2] % 4,
            $operator === Operator::Between => 2,
            default => 1,
        };
        $values = [];
        for ($position = 0; $position < $count; $position++) {
            $number = $numbers[3 + $position % 2] + $position;
            $fixed = CriteriaValues::of($name);
            $values[] = match (true) {
                // A full text needs a word; the other texts take any sign.
                $type === CriterionType::Text => ($name === 'full_text' ? 'x ' : '').self::TEXTS[$number % count(self::TEXTS)],
                $type === CriterionType::DateTime => self::DATES[$number % count(self::DATES)],
                $type === CriterionType::Duration => $number % 600,
                $fixed !== null => $fixed[$number % count($fixed)],
                default => 1 + $number % 30,
            };
        }
        if ($operator === Operator::Between) {
            // A range runs forwards: the ends are put in their order.
            usort($values, static fn (int|string $a, int|string $b): int => is_int($a) && is_int($b)
                ? $a <=> $b
                : (DateValue::span($a, '2026-12-31')[0] ?? '') <=> (DateValue::span($b, '2026-12-31')[0] ?? ''));
        }
        $role = $name === 'role_assignment' && $numbers[5] % 2 === 0 ? 1 + $numbers[5] % 9 : null;

        return new ListCriterion($name, $operator, $values, Linkage::cases()[$numbers[5] % 4], $role);
    }

    #[Requirement('FR-LST-081')]
    #[Requirement('FR-SRC-019')]
    #[Requirement('FR-SRC-020')]
    #[Requirement('FR-LST-005')]
    public function test_a_valid_definition_reads_back_equal_and_compiles_into_a_query(): void
    {
        $catalog = self::createStub(CriteriaCatalog::class);
        $definitions = new Definitions($catalog, $this->localTime());
        $compiler = $this->compiler([['public_holiday', '2026-12-25', null], ['school_holiday', '2026-12-28', 4], ['school_holiday', '2026-12-29', 4]]);

        $this->limitTo(PropertyRuns::count())
            // One number seeds all rows: nested vectors would take minutes to shrink.
            ->forAll(Generators::choose(1, 7), Generators::choose(0, 1_000_000_000), Generators::choose(0, 8))
            ->then(static function (int $kinds, int $seed, int $length) use ($definitions, $compiler): void {
                $chosen = array_values(array_filter(BookingKind::cases(), static fn (BookingKind $kind): bool => ($kinds & (1 << array_search($kind, BookingKind::cases(), true))) !== 0));
                $rows = [];
                for ($row = 0; $row < $length; $row++) {
                    $numbers = [];
                    for ($position = 0; $position < 6; $position++) {
                        $seed = ($seed * 1_103_515_245 + 12_345) % 2_147_483_648;
                        $numbers[] = intdiv($seed, 65_536) % 10_000;
                    }
                    $rows[] = $numbers;
                }
                $definition = new ListDefinition($chosen, array_map(self::criterion(...), $rows));

                self::assertSame([], $definitions->problems($definition), $definitions->write($definition));
                self::assertEquals($definition, $definitions->read($definitions->write($definition)));
                $query = $compiler->compile($definition);
                self::assertSame($chosen, $query->kinds);
                if ($length === 0) {
                    self::assertSame(BookingCondition::ALL, $query->condition->type);
                    self::assertSame([], $query->condition->parts);
                }
            });
    }

    #[Requirement('FR-LST-081')]
    public function test_any_text_is_read_as_a_definition_or_refused_and_never_fails(): void
    {
        $catalog = self::createStub(CriteriaCatalog::class);
        $definitions = new Definitions($catalog, $this->localTime());
        $pieces = Generators::elements('{', '}', '[', ']', '"version"', ':', '1', '2', ',', '"kinds"', '"criteria"', '"event"', '"attribute"', '"title"', '"operator"', '"contains"', '"values"', '"linkage"', '"and"', '"role"', 'null', 'true', ' ', '"a"');

        $this->limitTo(PropertyRuns::count())
            ->forAll(Generators::vector(30, $pieces), Generators::choose(0, 30))
            ->then(/** @param list<string> $chosen */ static function (array $chosen, int $length) use ($definitions): void {
                $read = $definitions->read(implode('', array_slice($chosen, 0, $length)));
                if ($read !== null) {
                    self::assertEquals($read, $definitions->read($definitions->write($read)));
                }
                self::assertTrue($read === null || $read->kinds === array_values($read->kinds));
            });
    }
}
