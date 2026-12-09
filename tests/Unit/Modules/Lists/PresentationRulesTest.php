<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Lists;

use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListSort;
use App\Modules\Lists\Domain\CriteriaDefaults;
use App\Modules\Lists\Domain\PresentationRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

/** The columns, the sort order and the colour rule of a list definition (ADR-0080 items 1 to 3 and 11). */
#[CoversClass(PresentationRules::class)]
#[UsesClass(CriteriaDefaults::class)]
final class PresentationRulesTest extends TestCase
{
    /**
     * @param  list<string>  $columns
     * @param  list<array{string, string}>  $sort
     * @return array{columns: list<array{attribute: string, label: ?string, width: ?string}>, sort: list<array{attribute: string, direction: string}>, colour: string}
     */
    private static function shown(array $columns = ['start'], array $sort = [['start', 'asc']], string $colour = 'default'): array
    {
        return [
            'columns' => array_map(static fn (string $attribute): array => ['attribute' => $attribute, 'label' => null, 'width' => null], $columns),
            'sort' => array_map(static fn (array $level): array => ['attribute' => $level[0], 'direction' => $level[1]], $sort),
            'colour' => $colour,
        ];
    }

    #[Requirement('FR-LST-063')]
    public function test_an_account_chooses_one_to_twenty_different_columns_that_can_be_shown(): void
    {
        self::assertTrue(PresentationRules::chosen(['title']));
        self::assertTrue(PresentationRules::chosen(array_slice(PresentationRules::columns(), 0, 20)));
        self::assertFalse(PresentationRules::chosen(array_slice(PresentationRules::columns(), 0, 21)));
        self::assertFalse(PresentationRules::chosen([]));
        self::assertFalse(PresentationRules::chosen(['title', 'start', 'title']));
        self::assertFalse(PresentationRules::chosen(['title', 'full_text']));
        self::assertFalse(PresentationRules::chosen(['title', 7]));
        self::assertFalse(PresentationRules::chosen([1 => 'title']));
        self::assertFalse(PresentationRules::chosen(['a' => 'title']));
    }

    #[Requirement('FR-LST-012')]
    #[Requirement('FR-LST-013')]
    public function test_a_list_has_one_to_twenty_columns_of_attributes_that_have_a_value_to_show(): void
    {
        self::assertSame([], PresentationRules::problems(self::shown()));
        self::assertSame([], PresentationRules::problems(self::shown(array_fill(0, 20, 'title'))));
        self::assertSame(['too_many_columns'], PresentationRules::problems(self::shown(array_fill(0, 21, 'title'))));
        self::assertSame(['no_column'], PresentationRules::problems(self::shown([])));
        // A stored list keeps a column that is gone: it is left out when the list is shown.
        self::assertSame([], PresentationRules::problems(self::shown(['title', 'full_text', 'colour'])));
        // To be saved, a column shows something that has a value to show and that the tenant offers.
        self::assertSame(['unknown_column'], PresentationRules::problems(self::shown(['start_date_holiday']), ['start_date_holiday']));
        self::assertSame(['unknown_column'], PresentationRules::problems(self::shown(['colour']), ['colour']));
        self::assertSame([], PresentationRules::problems(self::shown(['title', 'rooms']), ['rooms', 'title', 'full_text']));
        self::assertSame(['unknown_column'], PresentationRules::problems(self::shown(['title', 'rooms']), ['title', 'full_text']));
        self::assertSame(['unknown_column'], PresentationRules::problems(self::shown(['full_text']), ['title', 'full_text']));
        self::assertSame(['unknown_column'], PresentationRules::problems(self::shown(['title']), []));
    }

    #[Requirement('FR-LST-012')]
    public function test_every_column_is_a_shipped_attribute_and_the_default_ones_are_columns(): void
    {
        self::assertSame([], array_diff(PresentationRules::columns(), array_keys(CriteriaDefaults::shipped(['registration']))));
        self::assertSame([], array_diff(PresentationRules::DEFAULT_COLUMNS, PresentationRules::columns()));
        self::assertNotContains('full_text', PresentationRules::columns());
        self::assertNotContains('start_date_holiday', PresentationRules::columns());
        self::assertSame('start', PresentationRules::columns()[0]);
        // The states of the conflicts, the document types and the place in a series are columns (ADR-0080 item 2).
        self::assertSame([], array_diff(['room_conflict', 'equipment_conflict', 'document_type', 'occurrence_position'], PresentationRules::columns()));
        self::assertSame([null, null, PresentationRules::BY_DECLARATION, null], array_map(PresentationRules::order(...), ['room_conflict', 'equipment_conflict', 'document_type', 'occurrence_position']));
        self::assertSame([], array_diff(PresentationRules::COLOURS, array_keys(CriteriaDefaults::shipped())));
    }

    #[Requirement('FR-LST-012')]
    public function test_a_column_may_have_a_heading_of_sixty_characters_and_one_of_three_widths(): void
    {
        $column = static fn (?string $label, ?string $width): array => ['columns' => [['attribute' => 'title', 'label' => $label, 'width' => $width]]] + self::shown();

        self::assertSame([], PresentationRules::problems($column(str_repeat('ü', 60), 'narrow')));
        self::assertSame([], PresentationRules::problems($column('a', 'medium')));
        self::assertSame([], PresentationRules::problems($column(null, 'wide')));
        self::assertSame(['column_label'], PresentationRules::problems($column(str_repeat('a', 61), null)));
        self::assertSame(['column_label'], PresentationRules::problems($column('', null)));
        self::assertSame(['column_label'], PresentationRules::problems($column('  ', null)));
        self::assertSame(['column_width'], PresentationRules::problems($column(null, 'huge')));
        self::assertSame(['column_label', 'column_width'], PresentationRules::problems($column(' ', '')));
        self::assertSame(['narrow', 'medium', 'wide'], PresentationRules::WIDTHS);
    }

    #[Requirement('FR-LST-014')]
    #[Requirement('FR-LST-015')]
    #[Requirement('FR-LST-043')]
    public function test_a_list_is_ordered_by_one_to_three_attributes_that_have_one_value_to_order_by(): void
    {
        $sorted = static fn (array ...$sort): array => PresentationRules::problems(self::shown(['start'], array_values($sort)));

        self::assertSame([], $sorted(['rooms', 'desc'], ['title', 'asc'], ['start', 'desc']));
        self::assertSame(['no_sort'], $sorted());
        self::assertSame(['too_many_sorts'], $sorted(['rooms', 'asc'], ['title', 'asc'], ['start', 'asc'], ['end', 'asc']));
        self::assertSame(['unknown_sort'], $sorted(['involved_persons', 'asc']));
        self::assertSame(['unknown_sort'], $sorted(['role_assignment', 'asc']));
        self::assertSame(['unknown_sort'], $sorted(['weekday_of_start', 'asc']));
        self::assertSame(['unknown_sort'], $sorted(['full_text', 'asc']));
        self::assertSame(['unknown_sort'], $sorted(['start', 'asc'], ['start', 'desc']));
        self::assertSame(['unknown_sort'], $sorted(['start', 'up']));
        // An attribute is ordered by its value, by the declared order of its set, or by names.
        self::assertSame('value', PresentationRules::order('start'));
        self::assertSame('value', PresentationRules::order('title'));
        self::assertSame('value', PresentationRules::order('notice_board'));
        self::assertSame('declaration', PresentationRules::order('status'));
        self::assertSame('declaration', PresentationRules::order('room_approval_state'));
        self::assertSame('name', PresentationRules::order('rooms'));
        self::assertSame('name', PresentationRules::order('created_by'));
        self::assertNull(PresentationRules::order('involved_persons'));
        self::assertNull(PresentationRules::order('nothing'));
    }

    #[Requirement('FR-LST-017')]
    public function test_a_list_is_coloured_by_one_of_the_colour_attributes_or_the_default(): void
    {
        self::assertSame([], PresentationRules::problems(self::shown(colour: 'default')));
        foreach (PresentationRules::COLOURS as $attribute) {
            self::assertSame([], PresentationRules::problems(self::shown(colour: $attribute)), $attribute);
        }
        self::assertCount(16, PresentationRules::COLOURS);
        self::assertSame(['unknown_colour'], PresentationRules::problems(self::shown(colour: 'title')));
        self::assertSame(['unknown_colour'], PresentationRules::problems(self::shown(colour: '')));
    }

    public function test_every_problem_is_named_and_the_contract_says_the_same_as_the_rules(): void
    {
        $everything = ['columns' => [], 'sort' => [], 'colour' => 'x'];
        self::assertSame(['no_column', 'no_sort', 'unknown_colour'], PresentationRules::problems($everything));
        foreach ([PresentationRules::NO_COLUMN, PresentationRules::TOO_MANY_COLUMNS, PresentationRules::UNKNOWN_COLUMN, PresentationRules::COLUMN_LABEL, PresentationRules::COLUMN_WIDTH, PresentationRules::NO_SORT, PresentationRules::TOO_MANY_SORTS, PresentationRules::UNKNOWN_SORT, PresentationRules::UNKNOWN_COLOUR] as $code) {
            self::assertNotNull(DefinitionFault::tryFrom($code), $code);
        }
        self::assertSame(PresentationRules::DEFAULT_COLUMNS, ListColumn::DEFAULTS);
        self::assertSame(PresentationRules::MAX_COLUMNS, ListColumn::MAX);
        self::assertSame(PresentationRules::MAX_LABEL, ListColumn::LABEL_LENGTH);
        self::assertSame(PresentationRules::MAX_SORTS, ListSort::MAX);
        self::assertSame(PresentationRules::DEFAULT_SORT, ListSort::DEFAULT);
        self::assertSame(PresentationRules::DEFAULT_COLOUR, ListDefinition::DEFAULT_COLOUR);
    }
}
