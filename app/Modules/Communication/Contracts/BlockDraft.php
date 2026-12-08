<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * A content block as an editor saves it (FR-PUB-019 to FR-PUB-027, ADR-0099 items 9 to 11). `id`
 * names a stored block of the same post that is kept; without it the block is new. `text` is the
 * rich text of a paragraph, the markup of a raw HTML block, the reference of a video or the address
 * of a map. An image or file block without a new upload keeps the file it holds.
 */
final readonly class BlockDraft
{
    /** @param list<GalleryImageDraft> $gallery */
    public function __construct(
        public BlockType $type,
        public ?int $id = null,
        public string $text = '',
        public ?ImageUpload $image = null,
        public ?FileUpload $file = null,
        public ?string $credit = null,
        public ?ImagePlacement $placement = null,
        public ?string $label = null,
        public array $gallery = [],
    ) {}
}
