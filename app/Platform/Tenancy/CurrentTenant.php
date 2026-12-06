<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * The tenant the current request or job works for. Set only by the tenancy service, which also
 * points the connections and prefixes at it; read by everything else.
 */
final class CurrentTenant
{
    private ?Tenant $tenant = null;

    public function get(): Tenant
    {
        return $this->tenant ?? throw NoTenantContext::none();
    }

    public function find(): ?Tenant
    {
        return $this->tenant;
    }

    public function set(?Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }
}
