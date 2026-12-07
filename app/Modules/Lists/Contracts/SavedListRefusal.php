<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** A refused change to a saved list, with what the reason refers to. */
final readonly class SavedListRefusal
{
    /** @param list<DefinitionProblem> $rows the problems of the definition, for that reason */
    public function __construct(public SavedListProblem $problem, public array $rows = []) {}
}
