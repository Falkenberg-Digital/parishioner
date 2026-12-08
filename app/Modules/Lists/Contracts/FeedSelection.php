<?php

declare(strict_types=1);

namespace App\Modules\Lists\Contracts;

use App\Modules\Accounts\Contracts\FeedFormat;

/**
 * What a working feed address selects at the moment of the request (ADR-0102 items 5 and 6): the
 * account that reads it, the format, the list's name and the bookings in the list's order. A list that
 * is gone or archived selects nothing and has no name.
 */
final readonly class FeedSelection
{
    /** @param  list<int>  $bookings */
    public function __construct(
        public int $account,
        public FeedFormat $format,
        public ?string $name,
        public array $bookings,
    ) {}
}
