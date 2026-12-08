<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use Illuminate\Contracts\Cache\Repository;

/**
 * A number every change to what public output shows raises (ADR-0100 item 8): the cached responses
 * are kept under it, so the next request after a change is built anew. The cache is the tenant's
 * own, so the number is too.
 */
final readonly class PublicationVersion
{
    private const string KEY = 'public.version';

    public function __construct(private Repository $cache) {}

    public function current(): int
    {
        $value = $this->cache->get(self::KEY);

        return is_int($value) ? $value : 0;
    }

    public function raise(): void
    {
        if ($this->cache->increment(self::KEY) === false) {
            $this->cache->forever(self::KEY, 1);
        }
    }
}
