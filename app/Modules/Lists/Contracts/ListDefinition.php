<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Scheduling\Contracts\BookingKind;

/**
 * What a list or a search asks for and how it shows it (FR-LST-001, FR-LST-004, FR-LST-012 to
 * FR-LST-017, ADR-0077 item 1, ADR-0080 item 1): booking kinds, criteria in their order, columns,
 * a sort order and a colour rule. A definition without criteria asks for every booking of its
 * kinds; one that names no columns or no order has the default ones.
 */
final readonly class ListDefinition
{
    /** The colour rule of a definition that names none: the tenant's default assignment. */
    public const string DEFAULT_COLOUR = 'default';

    /** @var list<ListColumn> */
    public array $columns;

    /** @var list<ListSort> */
    public array $sort;

    /**
     * @param  list<BookingKind>  $kinds
     * @param  list<ListCriterion>  $criteria
     * @param  ?list<ListColumn>  $columns  null for the default columns
     * @param  ?list<ListSort>  $sort  null for the order by start
     * @param  string  $colour  the attribute bookings are coloured by, or `default`
     */
    public function __construct(public array $kinds, public array $criteria = [], ?array $columns = null, ?array $sort = null, public string $colour = self::DEFAULT_COLOUR)
    {
        $this->columns = $columns ?? array_map(static fn (string $attribute): ListColumn => new ListColumn($attribute), ListColumn::DEFAULTS);
        $this->sort = $sort ?? [new ListSort(ListSort::DEFAULT)];
    }
}
