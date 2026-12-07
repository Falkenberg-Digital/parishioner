<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Scheduling\Contracts\BookingKind;

/**
 * What a list or a search asks for (FR-LST-001, FR-LST-004, ADR-0077 item 1): booking kinds and
 * criteria in their order. A definition without criteria asks for every booking of its kinds.
 */
final readonly class ListDefinition
{
    /**
     * @param  list<BookingKind>  $kinds
     * @param  list<ListCriterion>  $criteria
     */
    public function __construct(public array $kinds, public array $criteria = []) {}
}
