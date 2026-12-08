<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use DateTimeImmutable;

/**
 * A content block of a post as it is read (FR-PUB-019 to FR-PUB-027, ADR-0099 items 9 to 11). Only
 * the values of its own type are set: `text` holds the sanitised rich text of a paragraph or the
 * sanitised markup of a raw HTML block.
 */
final readonly class ContentBlock
{
    /** @param list<GalleryImage> $gallery */
    public function __construct(
        public int $id,
        public int $position,
        public BlockType $type,
        public ?string $text,
        public ?BlockFile $file,
        public ?string $credit,
        public ?ImagePlacement $placement,
        public ?string $label,
        public ?VideoReference $video,
        public ?MapLocation $map,
        public array $gallery,
        public int $createdBy,
        public DateTimeImmutable $createdAt,
    ) {}
}
