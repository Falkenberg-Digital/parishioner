<?php

declare(strict_types=1);

namespace App\Platform\Infrastructure\Settings;

use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\TenantNames;

/**
 * The current tenant's display name, a tenant setting (ADR-0041 item 1): the tenant's key stands in
 * until a name is saved. A change is audited by the settings.
 */
final readonly class TenantName
{
    public const string KEY = 'tenant.name';

    public function __construct(private TenantSettings $settings, private CurrentTenant $tenant) {}

    public function current(): string
    {
        return $this->settings->get(self::KEY) ?? $this->tenant->get()->key;
    }

    /** Whether the name was accepted; a refused name changes nothing. */
    public function save(string $given): bool
    {
        $name = TenantNames::normalise($given);
        if ($name === null) {
            return false;
        }
        $this->settings->put(self::KEY, $name);

        return true;
    }
}
