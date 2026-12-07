<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

use App\Modules\Lists\Contracts\ListCriterion;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListDefinitions;
use App\Modules\Lists\Contracts\ListEvaluation;
use App\Modules\Scheduling\Contracts\BookingQuery;
use App\Modules\Scheduling\Contracts\BookingSearch;
use InvalidArgumentException;

/**
 * The one evaluation (ADR-0077 item 10): a definition is checked, compiled and handed to
 * Scheduling, for a count and for a page alike. Nothing is kept between two calls.
 */
final readonly class Evaluation implements ListEvaluation
{
    public function __construct(private ListDefinitions $definitions, private DefinitionCompiler $compiler, private BookingSearch $search) {}

    public function count(ListDefinition $definition, ?int $reader = null): int
    {
        return $this->search->count($this->query($definition, $reader));
    }

    public function page(ListDefinition $definition, int $offset, int $limit, ?int $reader = null): array
    {
        return $this->search->page($this->query($definition, $reader), $offset, $limit);
    }

    private function query(ListDefinition $definition, ?int $reader): BookingQuery
    {
        $problems = $this->definitions->problems($definition);
        if ($problems !== []) {
            $first = $problems[0];
            $where = $first->row === null ? 'the definition' : "row {$first->row}";

            throw new InvalidArgumentException("The list definition cannot be evaluated: {$first->fault->value} in {$where}.");
        }

        return $this->compiler->compile(new ListDefinition($definition->kinds, array_map(
            static fn (ListCriterion $criterion): ListCriterion => self::read($criterion, $reader),
            $definition->criteria,
        )));
    }

    /**
     * The row as its reader meets it: "me" becomes the reader, and without a reader a person no
     * booking names (ADR-0079 item 4).
     */
    private static function read(ListCriterion $criterion, ?int $reader): ListCriterion
    {
        // Only a criterion that takes a person passes the checks with this value.
        $values = array_map(static fn (int|string $value): int|string => $value === ListCriterion::READER ? ($reader ?? 0) : $value, $criterion->values);

        return new ListCriterion($criterion->attribute, $criterion->operator, array_values(array_unique($values)), $criterion->linkage, $criterion->role);
    }
}
