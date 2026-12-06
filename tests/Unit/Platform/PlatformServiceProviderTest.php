<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\OperationLog;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantJobs;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\PlatformServiceProvider;
use App\Platform\Release\ReleaseName;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\JobTenant;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantPrefixes;
use App\Platform\Tenancy\TenantStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionProperty;
use RuntimeException;
use Tests\Support\Jobs\RecordPlatformWork;
use Tests\Support\Requirement;
use Tests\TestCase;

/** ADR-0021, ADR-0022, ADR-0031: the platform names the release, offers its commands and hooks tenancy into the queue. */
#[CoversClass(PlatformServiceProvider::class)]
#[UsesClass(ReleaseName::class)]
#[UsesClass(CurrentTenant::class)]
#[UsesClass(TenantJobs::class)]
#[UsesClass(Tenancy::class)]
#[UsesClass(TenantPrefixes::class)]
#[UsesClass(TenantRegistry::class)]
#[UsesClass(OperationLog::class)]
#[UsesClass(JobTenant::class)]
#[UsesClass(Tenant::class)]
#[UsesClass(TenantSettings::class)]
#[UsesClass(AuditTable::class)]
#[UsesClass(AuditContext::class)]
#[UsesClass(ProvisionDatabaseCommand::class)]
#[UsesClass(AccountsServiceProvider::class)]
#[UsesClass(PeopleServiceProvider::class)]
#[Requirement('NFR-OPS-011')]
final class PlatformServiceProviderTest extends TestCase
{
    public function test_the_release_name_is_read_from_the_application_root_once(): void
    {
        $name = $this->app->make(ReleaseName::class);

        self::assertSame('development', $name->current());
        self::assertSame($name, $this->app->make(ReleaseName::class));
    }

    /** @return iterable<string, array{class-string}> */
    public static function tenancyServices(): iterable
    {
        foreach ([CurrentTenant::class, TenantJobs::class, TenantPrefixes::class, TenantRegistry::class, OperationLog::class, TenantSettings::class] as $class) {
            yield class_basename($class) => [$class];
        }
    }

    /** @param class-string $class */
    #[DataProvider('tenancyServices')]
    #[Requirement('NFR-TEN-002')]
    public function test_each_tenancy_service_exists_once_per_request_or_job(string $class): void
    {
        self::assertSame($this->app->make($class), $this->app->make($class));
    }

    #[Requirement('NFR-SEC-037')]
    public function test_the_audit_trail_shares_one_context_per_process(): void
    {
        $this->app->make(AuditContext::class)->operator('ops@example.ch');

        self::assertSame($this->app->make(AuditTrail::class), $this->app->make(AuditTable::class));
        self::assertSame($this->app->make(AuditTable::class), $this->app->make(AuditTable::class));
        self::assertSame('ops@example.ch', $this->app->make(AuditContext::class)->label());
    }

    #[Requirement('NFR-TEN-004')]
    public function test_the_prefixes_start_from_the_configured_cache_prefix_and_the_storage_folder(): void
    {
        $tenant = new Tenant(3, 'baden', TenantStatus::Active, 'db', 'user', 'pw');
        $prefixes = $this->app->make(TenantPrefixes::class);

        self::assertSame(config('cache.prefix').'tenant-3:', $prefixes->cache($tenant));
        self::assertSame(storage_path('app').'/tenants/baden/local', $prefixes->storage($tenant, 'local'));
    }

    #[Requirement('NFR-TEN-003')]
    public function test_a_queued_job_carries_the_tenant_that_is_set(): void
    {
        $tenant = new Tenant(3, 'baden', TenantStatus::Active, 'db', 'user', 'pw');
        $this->app->make(CurrentTenant::class)->set($tenant);
        $queue = new class extends Queue
        {
            /** @return array<mixed> */
            public function payloadFor(object $job): array
            {
                return (array) json_decode($this->createPayload($job, 'default'), true);
            }
        };
        $queue->setContainer($this->app);

        self::assertSame(3, $queue->payloadFor(new RecordPlatformWork)['tenant']);
    }

    /** @return iterable<string, array{callable(Job): object}> */
    public static function endsOfAJob(): iterable
    {
        yield 'processed' => [static fn (Job $job): object => new JobProcessed('database', $job)];
        yield 'failed' => [static fn (Job $job): object => new JobExceptionOccurred('database', $job, new RuntimeException('failed'))];
    }

    /** @param callable(Job): object $end */
    #[DataProvider('endsOfAJob')]
    #[Requirement('NFR-TEN-003')]
    public function test_a_job_runs_with_its_tenant_and_the_previous_tenant_is_set_again_after_it(callable $end): void
    {
        $tenant = new Tenant(3, 'baden', TenantStatus::Active, 'db', 'user', 'pw');
        $current = $this->app->make(CurrentTenant::class);
        $current->set($tenant);
        $job = $this->createStub(Job::class);
        $job->method('payload')->willReturn(['displayName' => RecordPlatformWork::class, 'tenant' => 3]);
        $events = $this->app->make(Dispatcher::class);

        $events->dispatch(new JobProcessing('database', $job));
        self::assertNull($current->find(), 'Platform work runs without a tenant.');

        $events->dispatch($end($job));
        self::assertSame($tenant, $current->find());
    }

    public function test_dates_are_immutable(): void
    {
        self::assertInstanceOf(CarbonImmutable::class, Date::now());
    }

    public function test_destructive_database_commands_are_refused_in_production_only(): void
    {
        $prohibited = static fn (): bool => (bool) (new ReflectionProperty(WipeCommand::class, 'prohibitedFromRunning'))->getValue();
        $provider = new PlatformServiceProvider($this->app);

        try {
            $this->app['env'] = 'production';
            $provider->boot();
            self::assertTrue($prohibited());

            $this->app['env'] = 'testing';
            $provider->boot();
            self::assertFalse($prohibited());
        } finally {
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_the_console_offers_the_provisioning_command(): void
    {
        $commands = $this->app->make(Kernel::class)->all();

        self::assertArrayHasKey('platform:provision-database', $commands);
        self::assertInstanceOf(ProvisionDatabaseCommand::class, $commands['platform:provision-database']);
    }
}
