<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * One image of a gallery block as an editor saves it: a new upload, or a file the gallery already
 * holds, with its source credit (FR-PUB-025, ADR-0099 item 9).
 */
final readonly class GalleryImageDraft
{
    public function __construct(
        public string $credit,
        public ?ImageUpload $upload = null,
        public ?int $file = null,
    ) {}
}
