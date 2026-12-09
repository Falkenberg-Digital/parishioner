<?php

declare(strict_types=1);

namespace App\Adapters\Http\Lists;

use App\Modules\Lists\Contracts\Criterion;
use App\Modules\Lists\Contracts\ListColumn;
use App\Modules\Lists\Contracts\ListDefinition;
use App\Modules\Lists\Contracts\ListView;

/** What one export of a list covers: the definition and view it reads, which rows, and its columns. */
final readonly class ListExportPlan
{
    /**
     * @param  int  $limit  the rows the file holds
     * @param  int  $total  the rows of the result without containment
     * @param  list<array{ListColumn, Criterion}>  $shown
     * @param  list<string>  $omitted  the headings of the columns left out
     * @param  bool  $byStart  whether the result runs by the start of its bookings
     */
    public function __construct(
        public string $name,
        public ListDefinition $definition,
        public ListView $view,
        public int $offset,
        public int $limit,
        public int $total,
        public array $shown,
        public array $omitted,
        public bool $byStart,
    ) {}
}
