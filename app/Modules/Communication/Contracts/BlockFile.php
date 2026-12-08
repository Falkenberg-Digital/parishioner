<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/** A stored file of a block as it is read: its id, original name, type, size and, for an image, its pixels. */
final readonly class BlockFile
{
    public function __construct(
        public int $id,
        public string $name,
        public string $mimeType,
        public int $bytes,
        public ?int $width = null,
        public ?int $height = null,
    ) {}
}
