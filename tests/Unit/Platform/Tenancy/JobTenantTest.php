<?php

declare(strict_types=1);

namespace Tests\Unit\Platform\Tenancy;

use App\Platform\Tenancy\JobTenant;
use App\Platform\Tenancy\NoTenantContext;
use App\Platform\Tenancy\RunsWithoutTenant;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Tests\Support\Requirement;

#[CoversClass(JobTenant::class)]
#[CoversClass(NoTenantContext::class)]
#[Requirement('NFR-TEN-003')]
#[UsesClass(Tenant::class)]
final class JobTenantTest extends TestCase
{
    public function test_a_job_queued_for_a_tenant_carries_its_identifier(): void
    {
        $tenant = new Tenant(42, 'baden', TenantStatus::Active, 'baden', 'baden', 'x');

        self::assertSame(['tenant' => 42], JobTenant::payload($tenant));
        self::assertSame(['tenant' => null], JobTenant::payload(null));
    }

    public function test_a_job_runs_for_the_tenant_it_carries(): void
    {
        self::assertSame(42, JobTenant::required(['tenant' => 42, 'displayName' => stdClass::class]));
        self::assertSame(1, JobTenant::required(['tenant' => 1]));
    }

    public function test_platform_work_runs_without_a_tenant(): void
    {
        $platformWork = new class implements RunsWithoutTenant {};

        self::assertNull(JobTenant::required(['tenant' => null, 'data' => ['commandName' => $platformWork::class]]));
        self::assertNull(JobTenant::required(['displayName' => $platformWork::class]));
        self::assertNull(JobTenant::required(['tenant' => 42, 'displayName' => $platformWork::class]), 'Platform work runs without a tenant, whoever queued it.');
    }

    /** @return iterable<string, array{array<mixed>, string}> */
    public static function withoutTenant(): iterable
    {
        yield 'no tenant entry' => [['data' => ['commandName' => stdClass::class]], 'stdClass'];
        yield 'null tenant' => [['tenant' => null, 'displayName' => stdClass::class], 'stdClass'];
        yield 'zero' => [['tenant' => 0, 'displayName' => stdClass::class], 'stdClass'];
        yield 'negative' => [['tenant' => -3, 'displayName' => stdClass::class], 'stdClass'];
        yield 'text instead of a number' => [['tenant' => '42', 'displayName' => stdClass::class], 'stdClass'];
        yield 'no name either' => [['tenant' => null], 'without a name'];
        yield 'empty command name' => [['data' => ['commandName' => '']], 'without a name'];
        yield 'command name preferred over the display name' => [['data' => ['commandName' => stdClass::class], 'displayName' => 'Other'], 'stdClass'];
    }

    /** @param array<mixed> $payload */
    #[DataProvider('withoutTenant')]
    public function test_a_job_without_a_tenant_is_refused_and_named(array $payload, string $named): void
    {
        $this->expectExceptionObject(new NoTenantContext("The job {$named} carries no tenant and is not platform work; it was not run."));

        JobTenant::required($payload);
    }
}
