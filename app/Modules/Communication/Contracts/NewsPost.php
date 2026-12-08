<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

use DateTimeImmutable;

/**
 * A news post as it is read (FR-PUB-001, ADR-0099 item 1): its content, its period as the editor gave
 * it and as instants (`endsAt` is the first instant after it, twelve months after the start when no
 * end is given), its stored status and its state at the moment it was read, its fixed position and
 * areas, and who created and last changed it. The title and lead of an event post fall back to its
 * booking's (FR-PUB-035); `event` holds what the editor gave.
 */
final readonly class NewsPost
{
    /**
     * @param  list<int>  $areas
     * @param  list<ContentBlock>  $blocks  in their order; filled when one post is read (find)
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $lead,
        public ?string $author,
        public ?PostImage $image,
        public PostMoment $start,
        public ?PostMoment $end,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public PostStatus $status,
        public PostState $state,
        public ?int $fixedPosition,
        public array $areas,
        public int $createdBy,
        public DateTimeImmutable $createdAt,
        public int $changedBy,
        public DateTimeImmutable $changedAt,
        public array $blocks = [],
        public ?EventLink $event = null,
    ) {}
}
