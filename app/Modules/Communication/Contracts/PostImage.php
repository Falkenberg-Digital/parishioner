<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** The image of a post as stored: the cropped file, its size and its source credit (FR-PUB-002, FR-PUB-003, ADR-0099 item 8). */
final readonly class PostImage
{
    public function __construct(
        public int $file,
        public string $credit,
        public int $width,
        public int $height,
    ) {}
}
