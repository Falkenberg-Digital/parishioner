<?php

declare(strict_types=1);

namespace App\Platform\Export;

use Closure;
use InvalidArgumentException;

/**
 * What an export holds before it becomes a file (ADR-0103 items 1 and 2): a title, the headings, the
 * rows in their order and the notes the file states, such as columns that were left out or a row
 * limit. It carries no identifier the reader does not see.
 */
final readonly class ExportTable
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<ExportCell>>  $rows  each as long as the headings
     * @param  list<string>  $notes  sentences the file states once, before the rows
     * @param  ?Closure(): list<string>  $closing  sentences the file states after the rows, known once they were written
     */
    public function __construct(
        public string $title,
        public array $headings,
        public iterable $rows,
        public array $notes = [],
        public ?Closure $closing = null,
    ) {
        if ($headings === []) {
            throw new InvalidArgumentException('An export has at least one column.');
        }
    }

    /** @return list<string> */
    public function closingNotes(): array
    {
        return $this->closing === null ? [] : ($this->closing)();
    }
}
