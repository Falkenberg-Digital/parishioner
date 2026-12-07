<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

/** One problem of a list definition: the position of the row it is in, or null for the definition as a whole. */
final readonly class DefinitionProblem
{
    public function __construct(public ?int $row, public DefinitionFault $fault) {}
}
