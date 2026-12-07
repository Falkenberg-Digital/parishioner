<?php

declare(strict_types=1);

namespace App\Modules\Lists\Application;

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

    public function count(ListDefinition $definition): int
    {
        return $this->search->count($this->query($definition));
    }

    public function page(ListDefinition $definition, int $offset, int $limit): array
    {
        return $this->search->page($this->query($definition), $offset, $limit);
    }

    private function query(ListDefinition $definition): BookingQuery
    {
        $problems = $this->definitions->problems($definition);
        if ($problems !== []) {
            $first = $problems[0];
            $where = $first->row === null ? 'the definition' : "row {$first->row}";

            throw new InvalidArgumentException("The list definition cannot be evaluated: {$first->fault->value} in {$where}.");
        }

        return $this->compiler->compile($definition);
    }
}
