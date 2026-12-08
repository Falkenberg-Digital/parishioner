<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use App\Platform\Catalog\CatalogEnumeration;

/** The type of a content block of a news post (FR-PUB-019, ADR-0099 item 9). */
#[CatalogEnumeration('Content block type')]
enum BlockType: string
{
    case Paragraph = 'paragraph';
    case Image = 'image';
    case File = 'file';
    case Video = 'video';
    case Map = 'map';
    case Gallery = 'gallery';
    case RawHtml = 'raw_html';
}
