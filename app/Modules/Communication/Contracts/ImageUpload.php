<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** An image uploaded with a post, to be cropped and stored (FR-PUB-003, ADR-0099 item 8). */
final readonly class ImageUpload
{
    public function __construct(
        public string $path,
        public string $fileName,
        public CropRegion $crop,
    ) {}
}
