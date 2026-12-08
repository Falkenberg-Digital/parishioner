<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * A news post as an editor saves it (FR-PUB-001, FR-PUB-002, FR-PUB-005, FR-PUB-028, FR-PUB-043,
 * ADR-0099 items 1, 2, 7, 8 and 12). The image is a new upload, the stored image kept (with
 * `keepImage`), or none; its source credit is given with either.
 */
final readonly class PostDraft
{
    /** @param list<int> $areas */
    public function __construct(
        public string $title,
        public string $lead,
        public ?string $author,
        public PostMoment $start,
        public ?PostMoment $end,
        public ?int $fixedPosition = null,
        public array $areas = [],
        public ?ImageUpload $image = null,
        public bool $keepImage = false,
        public ?string $imageCredit = null,
    ) {}
}
