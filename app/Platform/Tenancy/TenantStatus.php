<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

/**
 * The lifecycle of a tenant (FR-ADM-001). Only an active tenant is served: sign-in, sessions,
 * public output and background work all stop while it is suspended or closed (FR-ADM-002, ADR-0031
 * item 3). The entity attribute `active` of the catalog is true exactly for `Active`.
 */
enum TenantStatus: string
{
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function isServed(): bool
    {
        return $this === self::Active;
    }

    /** A tenant moves freely between the three statuses (FR-ADM-001 criterion 2); a change to the same status is no change. */
    public function mayChangeTo(self $next): bool
    {
        return $this !== $next;
    }
}
