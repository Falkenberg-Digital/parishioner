<?php

declare(strict_types=1);

namespace App\Platform\Tenancy;

use RuntimeException;

/**
 * Thrown when work that needs a tenant runs without one. Nothing falls back to a default tenant
 * (NFR-TEN-003 criterion 2, ADR-0031 items 4 and 7).
 */
final class NoTenantContext extends RuntimeException
{
    public static function forJob(string $job): self
    {
        return new self("The job {$job} carries no tenant and is not platform work; it was not run.");
    }

    public static function none(): self
    {
        return new self('No tenant is set for this work.');
    }
}
