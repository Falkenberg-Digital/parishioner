<?php

declare(strict_types=1);

namespace App\Modules\People\Contracts;

/** One page of a directory view and the number of persons that match in all (FR-DIR-022). */
final readonly class DirectoryPage
{
    /** @param list<PersonDetails> $people */
    public function __construct(public array $people, public int $total, public int $page, public int $size) {}

    public function lastPage(): int
    {
        return max(1, intdiv($this->total + $this->size - 1, $this->size));
    }
}
