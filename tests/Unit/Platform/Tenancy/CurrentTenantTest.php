<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\NoTenantContext;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantNotServed;
use App\Platform\Tenancy\TenantStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Requirement;

#[CoversClass(CurrentTenant::class)]
#[CoversClass(NoTenantContext::class)]
#[CoversClass(TenantNotServed::class)]
#[Requirement('NFR-TEN-003')]
#[UsesClass(Tenant::class)]
final class CurrentTenantTest extends TestCase
{
    public function test_without_a_tenant_nothing_falls_back_to_a_default(): void
    {
        $current = new CurrentTenant;

        self::assertNull($current->find());
        $this->expectExceptionObject(new NoTenantContext('No tenant is set for this work.'));
        $current->get();
    }

    public function test_the_tenant_that_was_set_is_read_back_until_it_is_cleared(): void
    {
        $current = new CurrentTenant;
        $tenant = new Tenant(3, 'baden', TenantStatus::Active, 'baden', 'baden', 'x');

        $current->set($tenant);
        self::assertSame($tenant, $current->get());
        self::assertSame($tenant, $current->find());

        $current->set(null);
        self::assertNull($current->find());
    }

    #[Requirement('FR-ADM-002')]
    public function test_work_for_a_tenant_that_is_not_served_names_the_reason(): void
    {
        self::assertSame('Tenant 4 is suspended and is not served.', TenantNotServed::because(4, TenantStatus::Suspended)->getMessage());
        self::assertSame('Tenant 4 is not registered and is not served.', TenantNotServed::because(4, null)->getMessage());
    }
}
