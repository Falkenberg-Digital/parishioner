<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

use RuntimeException;

/** Thrown when work is started for a tenant that is suspended, closed or no longer registered (FR-ADM-002). */
final class TenantNotServed extends RuntimeException
{
    public static function because(int $id, ?TenantStatus $status): self
    {
        return new self(sprintf('Tenant %d is %s and is not served.', $id, $status === null ? 'not registered' : $status->value));
    }
}
