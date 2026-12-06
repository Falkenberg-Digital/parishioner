<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * The cache prefix and the storage folder of a tenant (NFR-TEN-002 criterion 3, NFR-TEN-004,
 * ADR-0031 item 6). Every cache key and every stored file of a tenant starts with these.
 */
final readonly class TenantPrefixes
{
    public function __construct(private string $cachePrefix, private string $storageRoot) {}

    public function cache(?Tenant $tenant): string
    {
        return $tenant === null ? $this->cachePrefix.'platform:' : "{$this->cachePrefix}tenant-{$tenant->id}:";
    }

    /** The folder below which every file of the tenant is stored; the platform's own files stay outside every tenant's. */
    public function storage(?Tenant $tenant, string $disk): string
    {
        $root = rtrim($this->storageRoot, '/');

        return $tenant === null ? "{$root}/platform/{$disk}" : "{$root}/tenants/{$tenant->key}/{$disk}";
    }

    /** Whether a path lies inside the tenant's own storage folder. A path with a `..` segment is never the tenant's. */
    public function owns(Tenant $tenant, string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        if (in_array('..', explode('/', $path), true)) {
            return false;
        }

        return str_starts_with($path, rtrim($this->storageRoot, '/')."/tenants/{$tenant->key}/");
    }
}
