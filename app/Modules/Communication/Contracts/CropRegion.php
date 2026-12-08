<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * The region of an uploaded image to keep (FR-PUB-003, ADR-0099 item 8), as fractions of the
 * image's width and height from its top left corner. The whole image is 0, 0, 1, 1.
 */
final readonly class CropRegion
{
    public function __construct(
        public float $x,
        public float $y,
        public float $width,
        public float $height,
    ) {}

    public static function whole(): self
    {
        return new self(0.0, 0.0, 1.0, 1.0);
    }

    /** Whether the region lies inside the image and is not empty. */
    public function valid(): bool
    {
        return $this->x >= 0 && $this->y >= 0 && $this->width > 0 && $this->height > 0
            && $this->x + $this->width <= 1.000001 && $this->y + $this->height <= 1.000001;
    }
}
