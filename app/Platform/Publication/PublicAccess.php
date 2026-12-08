<?php

declare(strict_types=1);

namespace App\Platform\Publication;

use App\Platform\Infrastructure\Settings\TenantSettings;

/**
 * Who may read the tenant's public output and how often (INT-WEB-012, INT-WEB-013, NFR-SEC-035,
 * NFR-TEN-006, ADR-0100 items 9 and 10): the allowed origins of the website, and the requests a
 * minute per client address and for the tenant as a whole. The tenant administrator keeps them.
 */
final readonly class PublicAccess
{
    public const int CLIENT_DEFAULT = 120;

    public const int TENANT_DEFAULT = 3000;

    public const int LIMIT_MIN = 10;

    public const int LIMIT_MAX = 100_000;

    public const int ORIGINS = 20;

    /** Seconds a response of public output may be kept, by the client and by the system (ADR-0100 item 8). */
    public const int LIFETIME = 30;

    private const string ORIGINS_KEY = 'public.origins';

    private const string CLIENT_KEY = 'public.limit_client';

    private const string TENANT_KEY = 'public.limit_tenant';

    public function __construct(private TenantSettings $settings) {}

    /** @return list<string> */
    public function origins(): array
    {
        $value = $this->settings->get(self::ORIGINS_KEY);

        return $value === null || $value === '' ? [] : explode("\n", $value);
    }

    public function allows(string $origin): bool
    {
        return in_array(strtolower($origin), $this->origins(), true);
    }

    public function clientLimit(): int
    {
        return self::number($this->settings->get(self::CLIENT_KEY), self::CLIENT_DEFAULT);
    }

    public function tenantLimit(): int
    {
        return self::number($this->settings->get(self::TENANT_KEY), self::TENANT_DEFAULT);
    }

    /**
     * Saves the origins and the limits; null when saved, or the first origin that is not an origin.
     *
     * @param  list<string>  $origins
     */
    public function change(array $origins, int $client, int $tenant): ?string
    {
        $clean = [];
        foreach ($origins as $origin) {
            $origin = strtolower(trim($origin));
            if ($origin === '') {
                continue;
            }
            if (self::origin($origin) === null) {
                return $origin;
            }
            $clean[] = $origin;
        }
        $this->settings->putMany([
            self::ORIGINS_KEY => implode("\n", array_slice(array_values(array_unique($clean)), 0, self::ORIGINS)),
            self::CLIENT_KEY => (string) self::bounded($client),
            self::TENANT_KEY => (string) self::bounded($tenant),
        ]);

        return null;
    }

    /** The origin as a browser sends it (scheme, host and a port other than the default), or null. */
    public static function origin(string $value): ?string
    {
        $parts = parse_url($value);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true) || ($parts['host'] ?? '') === '' || isset($parts['path']) || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private static function bounded(int $limit): int
    {
        return max(self::LIMIT_MIN, min(self::LIMIT_MAX, $limit));
    }

    private static function number(?string $value, int $default): int
    {
        return is_numeric($value) ? self::bounded((int) $value) : $default;
    }
}
