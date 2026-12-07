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

    /**
     * The micro statistic of a column (FR-LST-052 to FR-LST-054, ADR-0080 item 10): the bookings the
     * definition finds, narrowed as the view says, by the values of the attribute. It covers the
     * whole result, not a page of it. An instant counts by its local day; an organizer who is an
     * internal contact only counts as no value.
     *
     * @return list<ListTally> highest number of bookings first
     *
     * @throws InvalidArgumentException for a definition with problems, or an attribute that is no column or one of `ListColumn::UNCOUNTED`
     */
    public function statistic(ListDefinition $definition, string $attribute, ?ListView $view = null): array;

    /**
     * The values some bookings have for an attribute, as a criterion on it names them (ADR-0080
     * items 8 and 11): the cells and the colour rule of a result read them for the bookings of a
     * page. The states of the open conflicts of a booking are named with the gravest first.
     *
     * @param  list<int>  $bookings
     * @return array<int, list<int|string>> by booking; a booking without a value is not named
     *
     * @throws InvalidArgumentException for an attribute bookings have no values of
     */
    public function values(string $attribute, array $bookings): array;
}
