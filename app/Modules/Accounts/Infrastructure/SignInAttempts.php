<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Infrastructure;

use App\Modules\Accounts\Domain\SignInThrottle;
use App\Platform\Time\Clock;
use Illuminate\Contracts\Cache\Repository;

/**
 * Counts failed sign-ins per username and per source address in the tenant's cache (NFR-SEC-034,
 * ADR-0032 item 8). An attempt waits while either count asks for a delay.
 */
final readonly class SignInAttempts
{
    public function __construct(private Repository $cache, private Clock $clock) {}

    /** Seconds the attempt must still wait; 0 lets it through. */
    public function wait(string $username, string $address): int
    {
        $now = $this->clock->now()->getTimestamp();

        return max(array_map(fn (string $key): int => $this->waitFor($key, $now), $this->keys($username, $address)));
    }

    public function failed(string $username, string $address): void
    {
        $now = $this->clock->now()->getTimestamp();
        foreach ($this->keys($username, $address) as $key) {
            [$failures] = $this->current($key, $now);
            $this->cache->put($key, [$failures + 1, $now], SignInThrottle::WINDOW + SignInThrottle::CAP);
        }
    }

    /** A successful sign-in or an administrator's unlock clears the count of the account. */
    public function clear(string $username): void
    {
        $this->cache->forget($this->keys($username, '')[0]);
    }

    private function waitFor(string $key, int $now): int
    {
        [$failures, $last] = $this->current($key, $now);

        return SignInThrottle::wait($failures, $last, $now);
    }

    /**
     * The failures still counted at $now and the time of the last one: a count ends once the window
     * and the delay after the last failure have passed.
     *
     * @return array{int, int}
     */
    private function current(string $key, int $now): array
    {
        $entry = $this->cache->get($key);
        if (! is_array($entry) || ! is_int($entry[0] ?? null) || ! is_int($entry[1] ?? null)) {
            return [0, 0];
        }
        [$failures, $last] = [$entry[0], $entry[1]];

        return $now - $last > SignInThrottle::WINDOW + SignInThrottle::delay($failures) ? [0, 0] : [$failures, $last];
    }

    /** @return array{string, string} */
    private function keys(string $username, string $address): array
    {
        return ['sign-in:account:'.hash('sha256', mb_strtolower(trim($username))), 'sign-in:address:'.hash('sha256', $address)];
    }
}
