<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * Reads and writes the tenant of a queued job's payload (ADR-0031 item 7). A job carries the
 * tenant that queued it; a job that carries none may run only if its class is platform work.
 */
final class JobTenant
{
    public const string KEY = 'tenant';

    /** @return array{tenant: int|null} the payload entry for a job queued while $current is set */
    public static function payload(?Tenant $current): array
    {
        return [self::KEY => $current?->id];
    }

    /**
     * The tenant identifier a job must run for, or null for platform work, which always runs
     * without a tenant, whoever queued it.
     *
     * @param  array<mixed>  $payload
     *
     * @throws NoTenantContext when the job carries no tenant and is not platform work
     */
    public static function required(array $payload): ?int
    {
        $class = self::jobClass($payload);
        if ($class !== null && is_subclass_of($class, RunsWithoutTenant::class)) {
            return null;
        }
        $tenant = $payload[self::KEY] ?? null;
        if (is_int($tenant) && $tenant > 0) {
            return $tenant;
        }

        throw NoTenantContext::forJob($class ?? 'without a name');
    }

    /** @param array<mixed> $payload */
    private static function jobClass(array $payload): ?string
    {
        $data = $payload['data'] ?? null;
        $class = is_array($data) ? ($data['commandName'] ?? null) : null;
        $class ??= $payload['displayName'] ?? null;

        return is_string($class) && $class !== '' ? $class : null;
    }
}
