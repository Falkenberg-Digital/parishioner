<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/**
 * How a criterion joins the one before it (FR-LST-005, FR-LST-006, ADR-0077 item 3). A prioritised
 * value forms a priority group with the row before it.
 */
#[CatalogEnumeration('Criteria linkage')]
enum Linkage: string
{
    case And = 'and';
    case Or = 'or';
    case PrioritisedAnd = 'prioritised_and';
    case PrioritisedOr = 'prioritised_or';
}
