<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use InvalidArgumentException;

/**
 * The one evaluation of a list definition (FR-LST-002, FR-SRC-010, ADR-0077 item 10): results, hit
 * counts, exports, feeds and traffic lights all ask here. Nothing is cached, so a count and the
 * bookings behind it are the same question at the moment it is asked.
 */
interface ListEvaluation
{
    /**
     * @param  ?ListView  $view  who reads the list and what they narrowed it to; without one nobody reads it and nothing is narrowed
     *
     * @throws InvalidArgumentException for a definition with problems, or a view that orders by what cannot be ordered by
     */
    public function count(ListDefinition $definition, ?ListView $view = null): int;

    /**
     * The identifiers of one page of the bookings a definition finds, in the order of the view or,
     * without one, of the definition; every order ends with the start and the identifier.
     *
     * @return list<int>
     *
     * @throws InvalidArgumentException for a definition with problems, or a view that orders by what cannot be ordered by
     */
    public function page(ListDefinition $definition, int $offset, int $limit, ?ListView $view = null): array;
}
