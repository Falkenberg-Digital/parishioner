<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Contracts;

/**
 * One session of an account as its user sees it (NFR-SEC-004, ADR-0033 item 3). The handle names the
 * session without being its identifier, which never leaves the server. Instants are Unix seconds.
 */
final readonly class SessionSummary
{
    public function __construct(
        public string $handle,
        public ?string $address,
        public ?string $browser,
        public ?int $startedAt,
        public int $lastRequestAt,
        public bool $current,
    ) {}
}
