<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * A news post as an editor saves it (FR-PUB-001, FR-PUB-002, FR-PUB-005, FR-PUB-028, FR-PUB-043,
 * ADR-0099 items 1, 2, 7, 8 and 12). The image is a new upload, the stored image kept (with
 * `keepImage`), or none; its source credit is given with either. The blocks follow
 * FR-PUB-019 to FR-PUB-027.
 */
final readonly class PostDraft
{
    /**
     * @param  list<int>  $areas
     * @param  list<BlockDraft>|null  $blocks  the blocks in their order; null leaves a stored post's blocks as they are
     * @param  bool  $rawHtmlAllowed  whether the editor may add, change or remove raw HTML blocks (FR-PUB-026)
     * @param  EventTiming|null  $timing  the period of an event post, in place of start and end (FR-PUB-036, FR-PUB-037)
     */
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
        public ?array $blocks = null,
        public bool $rawHtmlAllowed = false,
        public ?EventTiming $timing = null,
    ) {}
}
