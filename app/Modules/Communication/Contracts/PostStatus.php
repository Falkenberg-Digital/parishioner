<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The stored status of a news post (FR-PUB-008, ADR-0099 item 1). */
#[CatalogEnumeration('Post status')]
enum PostStatus: string
{
    case Draft = 'draft';
    case Finished = 'finished';
    case Archived = 'archived';
}
