<?php

declare(strict_types=1);

namespace App\Modules\Communication\Contracts;

/**
 * What makes a news post an event post (FR-PUB-034 to FR-PUB-039, ADR-0099 item 13): its booking, its
 * timing, and the title and lead the editor gave, empty where the booking's stand in.
 */
final readonly class EventLink
{
    public function __construct(
        public int $booking,
        public EventTiming $timing,
        public string $title,
        public string $lead,
    ) {}
}
