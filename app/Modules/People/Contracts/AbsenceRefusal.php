<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** Every refused field of an absence, by field: person, group, type, ranges or ranges.N. */
final readonly class AbsenceRefusal
{
    /** @param non-empty-array<string, AbsenceProblem> $problems */
    public function __construct(public array $problems) {}
}
