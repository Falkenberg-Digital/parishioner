<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Accounts\Contracts\FeedFormat;
use App\Modules\Accounts\Contracts\TokenState;

/** A feed of one account for one saved list as its holder sees it, never its address (ADR-0102 item 3). Times are Unix seconds. */
final readonly class CalendarFeed
{
    public function __construct(
        public int $token,
        public int $list,
        public string $label,
        public FeedFormat $format,
        public int $createdAt,
        public int $expiresAt,
        public ?int $lastUsedAt,
        public int $uses,
        public TokenState $state,
    ) {}
}
