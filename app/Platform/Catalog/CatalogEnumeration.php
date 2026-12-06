<?php

declare(strict_types=1);

namespace App\Platform\Catalog;

use Attribute;

/**
 * Marks an enumeration that implements a value list of the catalog's enumerations by its heading;
 * gate D2 holds its cases to the catalog's values and order (NFR-MNT-014).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class CatalogEnumeration
{
    public function __construct(public string $name) {}
}
