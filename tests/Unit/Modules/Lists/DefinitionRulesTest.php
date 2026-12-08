<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Accounts\Contracts\CalendarDayKind;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\CriteriaValues;
use App\Modules\Lists\Domain\DateValue;
use App\Modules\Lists\Domain\DefinitionRules;
use App\Modules\Lists\Domain\LinkageGroups;
use App\Modules\Scheduling\Contracts\ApprovalState;
use App\Modules\Scheduling\Contracts\BookingKind;
use App\Modules\Scheduling\Contracts\DocumentType;
use App\Modules\Scheduling\Contracts\EventStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tests\Support\Requirement;

/** What makes a list definition valid (FR-SRC-019, FR-SRC-020, FR-LST-010, ADR-0077 item 5). */
#[CoversClass(DefinitionRules::class)]
#[CoversClass(CriteriaValues::class)]
#[CoversClass(DateValue::class)]
#[CoversClass(LinkageGroups::class)]
#[CoversClass(DefinitionFault::class)]
#[CoversClass(CriteriaDefaults::class)]
final class DefinitionRulesTest extends TestCase
{
    private const array ATTRIBUTES = [
        'title' => ['type' => 'text', 'operators' => ['contains', 'equals', 'is_empty'], 'kinds' => ['event', 'rental', 'blocked_period']],
        'full_text' => ['type' => 'text', 'operators' => ['contains'], 'kinds' => ['event', 'rental', 'blocked_period']],
        'start' => ['type' => 'datetime', 'operators' => ['on', 'before', 'after', 'between'], 'kinds' => ['event', 'rental', 'blocked_period']],
        'deadline' => ['type' => 'date', 'operators' => ['on', 'between'], 'kinds' => ['event']],
        'duration' => ['type' => 'duration', 'operators' => ['equals', 'between'], 'kinds' => ['event']],
        'count' => ['type' => 'number', 'operators' => ['greater_than', 'between'], 'kinds' => ['event']],
        'status' => ['type' => 'enum', 'operators' => ['is_one_of', 'is_none_of', 'is_empty'], 'kinds' => ['event']],
        'weekday_of_start' => ['type' => 'enum', 'operators' => ['is_one_of'], 'kinds' => ['event', 'rental', 'blocked_period']],
        'rental_status' => ['type' => 'enum', 'operators' => ['is_one_of'], 'kinds' => ['rental']],
        'notice_board' => ['type' => 'boolean', 'operators' => ['is_true', 'is_false'], 'kinds' => ['event']],
        'renter' => ['type' => 'reference', 'operators' => ['is_one_of'], 'kinds' => ['rental']],
        'rooms' => ['type' => 'reference_list', 'operators' => ['contains_any_of', 'contains_all_of', 'is_not_empty'], 'kinds' => ['event', 'rental', 'blocked_period']],
        'role_assignment' => ['type' => 'reference_list', 'operators' => ['contains_any_of', 'is_empty'], 'kinds' => ['event']],
        'odd' => ['type' => 'colour', 'operators' => ['equals'], 'kinds' => ['event']],
    ];

    /**
     * @param  list<int|string>  $values
     * @return array{attribute: string, operator: string, values: list<int|string>, linkage: string, role: ?int}
     */
    private static function row(string $attribute, string $operator, array $values = [], string $linkage = 'and', ?int $role = null): array
    {
        return ['attribute' => $attribute, 'operator' => $operator, 'values' => $values, 'linkage' => $linkage, 'role' => $role];
    }

    /** @return iterable<string, array{array{attribute: string, operator: string, values: list<int|string>, linkage: string, role: ?int}, ?string}> */
    public static function rows(): iterable
    {
        yield 'a text' => [self::row('title', 'contains', ['Chor']), null];
        yield 'a text of the greatest length' => [self::row('title', 'contains', [str_repeat('ä', 200)]), null];
        yield 'a text that is too long' => [self::row('title', 'contains', [str_repeat('ä', 201)]), 'value'];
        yield 'a text of blanks' => [self::row('title', 'contains', ['  ']), 'value'];
        yield 'a number for a text' => [self::row('title', 'contains', [7]), 'value'];
        yield 'no value for a text' => [self::row('title', 'contains'), 'value_count'];
        yield 'two values for a text' => [self::row('title', 'equals', ['a', 'b']), 'value_count'];
        yield 'empty takes no value' => [self::row('title', 'is_empty'), null];
        yield 'empty with a value' => [self::row('title', 'is_empty', ['a']), 'value_count'];
        yield 'a full text with a word' => [self::row('full_text', 'contains', ['- Chor!']), null];
        yield 'a full text without a word' => [self::row('full_text', 'contains', ['-- !']), 'value'];
        yield 'an attribute nobody ships' => [self::row('colour', 'equals', ['red']), 'unknown_attribute'];
        yield 'an operator the attribute does not take' => [self::row('title', 'starts_with', ['a']), 'operator'];
        yield 'an operator of another type' => [self::row('title', 'is_true'), 'operator'];
        yield 'a linkage nobody knows' => [self::row('title', 'contains', ['a'], 'xor'), 'unknown_linkage'];
        yield 'every linkage' => [self::row('title', 'contains', ['a'], 'prioritised_or'), null];

        yield 'a day' => [self::row('start', 'on', ['2026-12-24']), null];
        yield 'a wall time' => [self::row('start', 'before', ['2026-12-24T18:00']), null];
        yield 'a relative day' => [self::row('start', 'after', ['today-7']), null];
        yield 'a day that does not exist' => [self::row('start', 'on', ['2026-02-30']), 'value'];
        yield 'a range of days' => [self::row('start', 'between', ['2026-12-24', '2026-12-26']), null];
        yield 'a range of one day' => [self::row('start', 'between', ['2026-12-24', '2026-12-24']), null];
        yield 'a range from a wall time into its own day' => [self::row('start', 'between', ['2026-12-24T18:00', '2026-12-24']), null];
        yield 'a range of one minute' => [self::row('start', 'between', ['2026-12-24T18:00', '2026-12-24T18:00']), null];
        yield 'a range that ends before it starts' => [self::row('start', 'between', ['2026-12-25', '2026-12-24']), 'range'];
        yield 'a range that ends a minute before it starts' => [self::row('start', 'between', ['2026-12-24T18:00', '2026-12-24T17:59']), 'range'];
        yield 'a range from today' => [self::row('start', 'between', ['today', 'today+30']), null];
        yield 'a range that ends before today' => [self::row('start', 'between', ['today', '2026-12-30']), 'range'];
        yield 'a range to today' => [self::row('start', 'between', ['2026-12-30', 'today']), null];
        yield 'a range with one end' => [self::row('start', 'between', ['2026-12-24']), 'value_count'];
        yield 'a range with a wrong end' => [self::row('start', 'between', ['2026-12-24', 'later']), 'value'];
        yield 'a date takes a day' => [self::row('deadline', 'on', ['today+1']), null];
        yield 'a date takes no wall time' => [self::row('deadline', 'on', ['2026-12-24T18:00']), 'value'];
        yield 'a date takes no nonsense' => [self::row('deadline', 'on', ['soon']), 'value'];

        yield 'a duration' => [self::row('duration', 'equals', [0]), null];
        yield 'a negative duration' => [self::row('duration', 'equals', [-1]), 'value'];
        yield 'a duration as text' => [self::row('duration', 'equals', ['60']), 'value'];
        yield 'a range of durations' => [self::row('duration', 'between', [30, 30]), null];
        yield 'a range of durations the wrong way' => [self::row('duration', 'between', [31, 30]), 'range'];
        yield 'a number' => [self::row('count', 'greater_than', [12]), null];
        yield 'a range of numbers the wrong way' => [self::row('count', 'between', [10, 9]), 'range'];

        yield 'values of an enumeration' => [self::row('status', 'is_one_of', ['planned', 'confirmed']), null];
        yield 'a value the enumeration lacks' => [self::row('status', 'is_one_of', ['planned', 'postponed']), 'value'];
        yield 'a set without a value' => [self::row('status', 'is_none_of'), 'value_count'];
        yield 'a weekday' => [self::row('weekday_of_start', 'is_one_of', [1, 7]), null];
        yield 'a weekday as text' => [self::row('weekday_of_start', 'is_one_of', ['1']), 'value'];
        yield 'an eighth weekday' => [self::row('weekday_of_start', 'is_one_of', [8]), 'value'];
        yield 'an entry of a catalog' => [self::row('rental_status', 'is_one_of', [3]), null];
        yield 'an entry of a catalog by name' => [self::row('rental_status', 'is_one_of', ['confirmed']), 'value'];
        yield 'an entry of a catalog below one' => [self::row('rental_status', 'is_one_of', [0]), 'value'];

        yield 'a flag' => [self::row('notice_board', 'is_true'), null];
        yield 'a flag with a value' => [self::row('notice_board', 'is_false', [1]), 'value_count'];
        yield 'a reference' => [self::row('renter', 'is_one_of', [12]), null];
        yield 'a reference by name' => [self::row('renter', 'is_one_of', ['Anna']), 'value'];
        yield 'references' => [self::row('rooms', 'contains_all_of', [1, 2, 3]), null];
        yield 'the reader as a person' => [self::row('renter', 'is_one_of', ['me', 4]), null];
        yield 'the reader in a role' => [self::row('role_assignment', 'contains_any_of', ['me']), null];
        yield 'the reader as a room' => [self::row('rooms', 'contains_any_of', ['me']), 'value'];
        yield 'another word as a person' => [self::row('renter', 'is_one_of', ['you']), 'value'];
        yield 'a reference below one' => [self::row('rooms', 'contains_any_of', [1, 0]), 'value'];
        yield 'as many references as allowed' => [self::row('rooms', 'contains_any_of', range(1, 200)), null];
        yield 'too many references' => [self::row('rooms', 'contains_any_of', range(1, 201)), 'value_count'];
        yield 'not empty takes no value' => [self::row('rooms', 'is_not_empty'), null];
        yield 'a role for the assignment' => [self::row('role_assignment', 'contains_any_of', [4], 'and', 2), null];
        yield 'a role for an empty assignment' => [self::row('role_assignment', 'is_empty', [], 'and', 1), null];
        yield 'a role below one' => [self::row('role_assignment', 'contains_any_of', [4], 'and', 0), 'role'];
        yield 'a role for another attribute' => [self::row('rooms', 'contains_any_of', [4], 'and', 2), 'role'];
        yield 'a type nobody knows' => [self::row('odd', 'equals', ['x']), 'value'];
    }

    /** @param array{attribute: string, operator: string, values: list<int|string>, linkage: string, role: ?int} $row */
    #[DataProvider('rows')]
    #[Requirement('FR-SRC-019')]
    #[Requirement('FR-SRC-020')]
    #[Requirement('FR-LST-004')]
    public function test_a_row_names_an_attribute_an_operator_it_takes_and_values_of_its_type(array $row, ?string $problem): void
    {
        $problems = DefinitionRules::problems(['kinds' => ['event'], 'criteria' => [self::row('title', 'is_empty'), $row]], self::ATTRIBUTES, 'any', '2026-12-31');

        self::assertSame($problem === null ? [] : [[1, $problem]], $problems);
        if ($problem !== null) {
            self::assertNotNull(DefinitionFault::tryFrom($problem));
        }
    }

    #[Requirement('FR-LST-004')]
    public function test_a_definition_names_known_kinds_once_and_not_too_many_rows(): void
    {
        $rows = array_fill(0, 50, self::row('title', 'is_empty'));
        $check = static fn (array $kinds, array $criteria = []): array => DefinitionRules::problems(['kinds' => $kinds, 'criteria' => $criteria], self::ATTRIBUTES, 'any', '2026-12-31');

        self::assertSame([], $check(['event']));
        self::assertSame([], $check(['event', 'rental', 'blocked_period'], $rows));
        self::assertSame([[null, 'no_kind']], $check([]));
        self::assertSame([[null, 'unknown_kind']], $check(['event', 'party']));
        self::assertSame([[null, 'unknown_kind']], $check(['event', 'event']));
        self::assertSame([[null, 'too_many_rows']], $check(['event'], [...$rows, self::row('title', 'is_empty')]));
        // Every problem is named, the rows by their position.
        self::assertSame(
            [[null, 'no_kind'], [0, 'unknown_attribute'], [2, 'value_count']],
            $check([], [self::row('colour', 'equals', ['red']), self::row('title', 'is_empty'), self::row('title', 'contains')]),
        );
        foreach ([DefinitionRules::NO_KIND, DefinitionRules::UNKNOWN_KIND, DefinitionRules::TOO_MANY_ROWS, DefinitionRules::UNKNOWN_ATTRIBUTE, DefinitionRules::UNKNOWN_LINKAGE, DefinitionRules::OPERATOR, DefinitionRules::VALUE_COUNT, DefinitionRules::VALUE, DefinitionRules::RANGE, DefinitionRules::ROLE, DefinitionRules::NOT_APPLICABLE] as $code) {
            self::assertNotNull(DefinitionFault::tryFrom($code), $code);
        }
        // With the nine faults of the columns, the order and the colour rule.
        self::assertCount(20, DefinitionFault::cases());
    }

    #[Requirement('FR-LST-010')]
    #[Requirement('FR-SRC-007')]
    public function test_to_be_saved_a_row_applies_to_every_kind_of_the_definition(): void
    {
        $definition = ['kinds' => ['event', 'rental'], 'criteria' => [self::row('title', 'is_empty'), self::row('status', 'is_empty'), self::row('renter', 'is_one_of', [1])]];

        self::assertSame([], DefinitionRules::problems($definition, self::ATTRIBUTES, 'any', '2026-12-31'));
        self::assertSame([[1, 'not_applicable'], [2, 'not_applicable']], DefinitionRules::problems($definition, self::ATTRIBUTES, 'every', '2026-12-31'));
        self::assertSame([], DefinitionRules::problems(['kinds' => ['rental']] + ['criteria' => [self::row('renter', 'is_one_of', [1])]], self::ATTRIBUTES, 'every', '2026-12-31'));
        // To be searched, a row applies to one of the kinds (FR-SRC-007).
        self::assertSame([], DefinitionRules::problems($definition, self::ATTRIBUTES, 'one', '2026-12-31'));
        self::assertSame([[2, 'not_applicable']], DefinitionRules::problems(['kinds' => ['blocked_period', 'event']] + $definition, self::ATTRIBUTES, 'one', '2026-12-31'));
        self::assertSame([[0, 'not_applicable']], DefinitionRules::problems(['kinds' => ['blocked_period'], 'criteria' => [self::row('status', 'is_empty')]], self::ATTRIBUTES, 'one', '2026-12-31'));
        // Without a kind the missing kind is the problem, not the row.
        self::assertSame([[null, 'no_kind']], DefinitionRules::problems(['kinds' => [], 'criteria' => [self::row('status', 'is_empty')]], self::ATTRIBUTES, 'one', '2026-12-31'));
        self::assertSame(['any', 'one', 'every'], [DefinitionRules::ANY_KIND, DefinitionRules::ONE_KIND, DefinitionRules::EVERY_KIND]);
        // The operator is judged before the kinds.
        self::assertSame([[0, 'operator']], DefinitionRules::problems(['kinds' => ['rental'], 'criteria' => [self::row('status', 'contains', ['a'])]], self::ATTRIBUTES, 'every', '2026-12-31'));
    }

    #[Requirement('FR-SRC-005')]
    public function test_the_words_of_a_full_text_are_runs_of_letters_and_digits(): void
    {
        self::assertSame(['Chor', 'Orgel', '2026', 'Übung'], DefinitionRules::words(' Chor/Orgel 2026, «Übung» Chor'));
        self::assertSame([], DefinitionRules::words(' - ! '));
        self::assertSame([], DefinitionRules::words("\xff"));
    }

    #[Requirement('FR-SRC-023')]
    public function test_the_fixed_values_are_those_of_the_enumerations_and_belong_to_shipped_enumeration_attributes(): void
    {
        $values = static fn (array $cases): array => array_map(static fn (\BackedEnum $case): int|string => $case->value, $cases);
        $shipped = CriteriaDefaults::shipped();

        self::assertSame($values(BookingKind::cases()), CriteriaValues::of('booking_kind'));
        self::assertSame($values(EventStatus::cases()), CriteriaValues::of('status'));
        self::assertSame($values(ApprovalState::cases()), CriteriaValues::of('room_approval_state'));
        self::assertSame($values(ApprovalState::cases()), CriteriaValues::of('equipment_approval_state'));
        self::assertSame($values(DocumentType::cases()), CriteriaValues::of('document_type'));
        self::assertSame([1, 2, 3, 4, 5, 6, 7], CriteriaValues::of('weekday_of_start'));
        self::assertSame(['first', 'member', 'none'], CriteriaValues::of('occurrence_position'));
        self::assertSame(CriteriaValues::CONFLICT, CriteriaValues::of('room_conflict'));
        self::assertSame(CriteriaValues::CONFLICT, CriteriaValues::of('equipment_conflict'));
        // The enumeration Conflict state, and the value that finds a resolved conflict (ADR-0080 item 15).
        self::assertSame(['none', 'soft', 'hard', 'tight_turnaround', 'resolved'], CriteriaValues::CONFLICT);
        self::assertSame(CriteriaValues::HOLIDAY, CriteriaValues::of('start_date_holiday'));
        self::assertSame([CalendarDayKind::PublicHoliday->value, CalendarDayKind::SchoolHoliday->value, 'both', 'neither'], CriteriaValues::HOLIDAY);
        self::assertNull(CriteriaValues::of('rental_status'));
        // The website publication state, ready first (ADR-0098 item 8).
        self::assertSame(['ready', 'approval_outstanding', 'no_area', 'not_flagged'], CriteriaValues::of('web_publication'));
        self::assertCount(11, CriteriaValues::fixed());
        foreach (CriteriaValues::fixed() as $attribute) {
            self::assertSame('enum', $shipped[$attribute]['type'] ?? null, $attribute);
        }
        self::assertSame(['event', 'rental', 'blocked_period'], (new ReflectionClass(DefinitionRules::class))->getConstant('KINDS'));
    }
}
