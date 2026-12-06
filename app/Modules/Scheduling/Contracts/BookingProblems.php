<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Contracts;

/** Every refusal of one save, by field (FR-EVT-029 criterion 2). */
final readonly class BookingProblems
{
    /** @param non-empty-array<string, BookingProblem> $fields */
    public function __construct(public array $fields) {}
}
