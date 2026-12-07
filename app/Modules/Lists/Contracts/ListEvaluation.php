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
    /** @throws InvalidArgumentException for a definition with problems */
    public function count(ListDefinition $definition): int;

    /**
     * The identifiers of one page of the bookings a definition finds, by start and identifier.
     *
     * @return list<int>
     *
     * @throws InvalidArgumentException for a definition with problems
     */
    public function page(ListDefinition $definition, int $offset, int $limit): array;
}
