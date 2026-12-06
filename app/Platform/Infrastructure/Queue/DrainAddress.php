<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Queue;

/**
 * The path the hosting's task planner calls to start a drain (ADR-0036 item 7): signed by the
 * application key, so it needs no setting of its own and changes with the key.
 */
final readonly class DrainAddress
{
    public function __construct(private string $applicationKey) {}

    public function signature(): string
    {
        return substr(hash_hmac('sha256', 'platform-drain', $this->applicationKey), 0, 40);
    }

    public function path(): string
    {
        return '/_drain/'.$this->signature();
    }

    public function accepts(string $signature): bool
    {
        return $this->applicationKey !== '' && hash_equals($this->signature(), $signature);
    }
}
