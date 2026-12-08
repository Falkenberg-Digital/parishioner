<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use DateTimeImmutable;

/** The state of the last change notice of one record (INT-WEB-019). */
final readonly class WebsiteDelivery
{
    public function __construct(
        public string $state,
        public int $attempts,
        public ?DateTimeImmutable $attemptedAt,
        public ?string $reason,
        public ?DateTimeImmutable $deliveredAt,
    ) {}
}
