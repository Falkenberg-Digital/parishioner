<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Adapters\Http\CriterionLabels;
use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\DefinitionFault;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListSort;
use Illuminate\Http\Request;

/**
 * The columns and the sort order of a list as its editor edits them (FR-LST-012 to FR-LST-016,
 * ADR-0080 items 1 to 3): what the form offers, and the way between its rows and a definition.
 */
final readonly class ListPresentation
{
    /** More rows than a definition may have are not read at all. */
    private const int ROWS = 21;

    public function __construct(private ListDefinitions $definitions, private CriterionLabels $labels) {}

    /**
     * The attributes a column or a sort criterion may name, with their labels.
     *
     * @param  array<string, Criterion>  $entries  the entries the tenant offers
     * @return list<array{name: string, label: string, sortable: bool}>
     */
    public function offered(array $entries): array
    {
        $offered = [];
        foreach ($this->definitions->columns() as $attribute => $sortable) {
            if (isset($entries[$attribute]) && $entries[$attribute]->active) {
                $offered[] = ['name' => $attribute, 'label' => $this->labels->of($entries[$attribute]), 'sortable' => $sortable];
            }
        }

        return $offered;
    }

    /**
     * The attributes a list may colour its bookings by, with their labels (FR-LST-017).
     *
     * @param  array<string, Criterion>  $entries  the entries the tenant offers
     * @return list<array{name: string, label: string}>
     */
    public function colours(array $entries): array
    {
        $offered = [];
        foreach ($this->definitions->colours() as $attribute) {
            if (isset($entries[$attribute]) && $entries[$attribute]->active) {
                $offered[] = ['name' => $attribute, 'label' => $this->labels->of($entries[$attribute])];
            }
        }

        return $offered;
    }

    /**
     * The columns and the order of a definition as the rows of the form.
     *
     * @return array{columns: list<array{a: string, label: string, width: string}>, sort: list<array{a: string, d: string}>, colour: string}
     */
    public static function rows(ListDefinition $definition): array
    {
        return [
            'columns' => array_map(static fn (ListColumn $column): array => ['a' => $column->attribute, 'label' => $column->label ?? '', 'width' => $column->width ?? ''], $definition->columns),
            'sort' => array_map(static fn (ListSort $sort): array => ['a' => $sort->attribute, 'd' => $sort->descending ? 'desc' : 'asc'], $definition->sort),
            'colour' => $definition->colour,
        ];
    }

    /**
     * The columns and the order a form sent; null for the one it did not send at all.
     *
     * @return array{?list<ListColumn>, ?list<ListSort>}
     */
    public static function entered(Request $request): array
    {
        $text = static fn (mixed $value): string => is_string($value) ? trim($value) : '';
        $columns = $request->input('columns');
        $sort = $request->input('sort');
        $shown = [];
        foreach (array_slice(is_array($columns) ? $columns : [], 0, self::ROWS) as $column) {
            $column = is_array($column) ? $column : [];
            $shown[] = new ListColumn($text($column['a'] ?? null), $text($column['label'] ?? null) === '' ? null : $text($column['label'] ?? null), $text($column['width'] ?? null) === '' ? null : $text($column['width'] ?? null));
        }
        $order = [];
        foreach (array_slice(is_array($sort) ? $sort : [], 0, self::ROWS) as $level) {
            $level = is_array($level) ? $level : [];
            $order[] = new ListSort($text($level['a'] ?? null), $text($level['d'] ?? null) === 'desc');
        }

        return [is_array($columns) ? $shown : null, is_array($sort) ? $order : null];
    }

    /** The field of the form a fault of the presentation belongs to, or null for another fault. */
    public static function field(DefinitionFault $fault): ?string
    {
        return match ($fault) {
            DefinitionFault::NoColumn, DefinitionFault::TooManyColumns, DefinitionFault::UnknownColumn, DefinitionFault::ColumnLabel, DefinitionFault::ColumnWidth => 'columns',
            DefinitionFault::NoSort, DefinitionFault::TooManySorts, DefinitionFault::UnknownSort => 'sort',
            DefinitionFault::UnknownColour => 'colour',
            default => null,
        };
    }
}
