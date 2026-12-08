<?php

declare(strict_types=1);

namespace App\Platform\Export;

use Closure;
use Illuminate\Contracts\Cache\Repository;

/**
 * The computed calendars of the tenant's feeds (INT-CAL-018, ADR-0102 item 10): a feed is computed at
 * most once per refresh interval and kept in the tenant's cache under its token.
 */
final readonly class FeedCache
{
    public function __construct(private Repository $cache, private FeedSettings $settings) {}

    /** @param  Closure(): string  $compute */
    public function remember(int $token, Closure $compute): string
    {
        $key = 'feeds.calendar.'.$token;
        $stored = $this->cache->get($key);
        if (is_string($stored)) {
            return $stored;
        }
        $calendar = $compute();
        $this->cache->put($key, $calendar, $this->settings->interval() * 60);

        return $calendar;
    }

    public function forget(int $token): void
    {
        $this->cache->forget('feeds.calendar.'.$token);
    }
}
