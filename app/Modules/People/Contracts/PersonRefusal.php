<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** The fields of a person draft that are refused, each with its problem. */
final readonly class PersonRefusal
{
    /** @param non-empty-array<string, PersonProblem> $problems field name to its problem */
    public function __construct(public array $problems) {}
}
