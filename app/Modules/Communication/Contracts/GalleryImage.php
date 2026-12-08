<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** One stored image of a gallery block, in its order (FR-PUB-025). */
final readonly class GalleryImage
{
    public function __construct(
        public BlockFile $file,
        public string $credit,
    ) {}
}
