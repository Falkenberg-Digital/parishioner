<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** How the image of an image block is placed in its post (FR-PUB-021, ADR-0099 item 9). */
#[CatalogEnumeration('Image placement')]
enum ImagePlacement: string
{
    case Large = 'large';
    case Inline = 'inline';
}
