<?php

declare(strict_types=1);

namespace App\Platform\Export;

use App\Platform\Infrastructure\Settings\TenantSettings;

/**
 * How the tenant's calendar feeds are served (INT-CAL-009, INT-CAL-018, INT-CAL-020, ADR-0102 items
 * 7, 10 and 11): the refresh interval, the requests an hour per feed and for the tenant, and the
 * default times of the occupancy plan by booking kind. The tenant administrator keeps them.
 */
final readonly class FeedSettings
{
    public const int INTERVAL_DEFAULT = 15;

    public const int INTERVAL_MIN = 5;

    public const int INTERVAL_MAX = 1440;

    public const int TOKEN_DEFAULT = 60;

    public const int TENANT_DEFAULT = 6000;

    public const int LIMIT_MIN = 1;

    public const int LIMIT_MAX = 100_000;

    /** The default times of a booking kind the tenant did not set (ADR-0102 item 7). */
    public const array TIMES_DEFAULT = ['08:00', '22:00'];

    private const string INTERVAL_KEY = 'feeds.interval';

    private const string TOKEN_KEY = 'feeds.limit_token';

    private const string TENANT_KEY = 'feeds.limit_tenant';

    private const string TIMES_KEY = 'feeds.default_times';

    public function __construct(private TenantSettings $settings) {}

    /** Minutes a feed is kept before it is computed again. */
    public function interval(): int
    {
        return self::number($this->settings->get(self::INTERVAL_KEY), self::INTERVAL_DEFAULT, self::INTERVAL_MIN, self::INTERVAL_MAX);
    }

    /** Requests an hour one feed answers. */
    public function tokenLimit(): int
    {
        return self::number($this->settings->get(self::TOKEN_KEY), self::TOKEN_DEFAULT, self::LIMIT_MIN, self::LIMIT_MAX);
    }

    /** Requests an hour the tenant's feeds answer together. */
    public function tenantLimit(): int
    {
        return self::number($this->settings->get(self::TENANT_KEY), self::TENANT_DEFAULT, self::LIMIT_MIN, self::LIMIT_MAX);
    }

    /** @return array<string, array{string, string}> the default start and end, HH:MM, by booking kind that has them */
    public function defaultTimes(): array
    {
        $stored = json_decode($this->settings->get(self::TIMES_KEY) ?? '', true);
        $times = [];
        foreach (is_array($stored) ? $stored : [] as $kind => $pair) {
            $valid = is_string($kind) && is_array($pair) ? self::pair(array_values($pair)) : null;
            if ($valid !== null) {
                $times[$kind] = $valid;
            }
        }

        return $times;
    }

    /** @return array{string, string} the default start and end of a booking kind */
    public function timesOf(string $kind): array
    {
        return $this->defaultTimes()[$kind] ?? self::TIMES_DEFAULT;
    }

    /**
     * Saves the settings; false, saving nothing, when a time pair is not two times with the start before the end.
     *
     * @param  array<string, list<string>>  $times
     */
    public function change(int $interval, int $token, int $tenant, array $times): bool
    {
        $clean = [];
        foreach ($times as $kind => $pair) {
            $valid = self::pair($pair);
            if ($valid === null) {
                return false;
            }
            $clean[$kind] = $valid;
        }
        $this->settings->putMany([
            self::INTERVAL_KEY => (string) min(self::INTERVAL_MAX, max(self::INTERVAL_MIN, $interval)),
            self::TOKEN_KEY => (string) min(self::LIMIT_MAX, max(self::LIMIT_MIN, $token)),
            self::TENANT_KEY => (string) min(self::LIMIT_MAX, max(self::LIMIT_MIN, $tenant)),
            self::TIMES_KEY => json_encode($clean, JSON_THROW_ON_ERROR),
        ]);

        return true;
    }

    /**
     * @param  list<mixed>  $pair
     * @return ?array{string, string}
     */
    public static function pair(array $pair): ?array
    {
        if (count($pair) !== 2 || ! is_string($pair[0]) || ! is_string($pair[1])) {
            return null;
        }
        foreach ($pair as $time) {
            if (preg_match('/\A([01]\d|2[0-3]):[0-5]\d\z/', $time) !== 1) {
                return null;
            }
        }

        return $pair[0] < $pair[1] ? [$pair[0], $pair[1]] : null;
    }

    private static function number(?string $value, int $default, int $min, int $max): int
    {
        return $value !== null && ctype_digit($value) ? min($max, max($min, (int) $value)) : $default;
    }
}
