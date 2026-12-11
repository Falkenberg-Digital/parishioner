<?php

declare(strict_types=1);

namespace Tests\Unit\Platform;

use App\Adapters\Http\HttpServiceProvider;
use App\Modules\Accounts\Infrastructure\AccountsServiceProvider;
use App\Modules\Communication\Infrastructure\CommunicationServiceProvider;
use App\Modules\Communication\Infrastructure\DigestTask;
use App\Modules\Communication\Infrastructure\NoticeRetention;
use App\Modules\Communication\Infrastructure\NoticeScheduleSettings;
use App\Modules\Communication\Infrastructure\PostArchiving;
use App\Modules\Lists\Infrastructure\ListsServiceProvider;
use App\Modules\Metrics\Infrastructure\MetricsServiceProvider;
use App\Modules\People\Infrastructure\PeopleServiceProvider;
use App\Modules\Registration\Infrastructure\RegistrationServiceProvider;
use App\Modules\Scheduling\Infrastructure\SchedulingServiceProvider;
use App\Platform\Audit\AuditTrail;
use App\Platform\Export\ExportFiles;
use App\Platform\Export\ExportRetention;
use App\Platform\Export\ExportSettings;
use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Infrastructure\Audit\AuditRetention;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\Infrastructure\Outbox\OutboxRelay;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Queue\DrainAddress;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use App\Platform\Infrastructure\Queue\JobAttempts;
use App\Platform\Infrastructure\Queue\TenantDatabaseQueue;
use App\Platform\Infrastructure\Queue\TenantQueueConnector;
use App\Platform\Infrastructure\Schedule\ScheduledTasks;
use App\Platform\Infrastructure\Schedule\ScheduleRuns;
use App\Platform\Infrastructure\Schedule\ScheduleStep;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\OperationLog;
use App\Platform\Infrastructure\Tenancy\Tenancy;
use App\Platform\Infrastructure\Tenancy\TenantJobs;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Localisation\Regional;
use App\Platform\Outbox\Outbox;
use App\Platform\PlatformServiceProvider;
use App\Platform\Release\ReleaseName;
use App\Platform\Release\ReleaseVersion;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\JobTenant;
use App\Platform\Tenancy\Tenant;
use App\Platform\Tenancy\TenantPrefixes;
use App\Platform\Tenancy\TenantStatus;
use App\Platform\Time\FrozenClock;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Queue\Queue;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use ReflectionProperty;
use RuntimeException;
use Tests\Support\Jobs\RecordPlatformWork;
use Tests\Support\Jobs\WaitsItsOwnTime;
use Tests\Support\Requirement;
use Tests\TestCase;

/** ADR-0021, ADR-0022, ADR-0031: the platform names the release, offers its commands and hooks tenancy into the queue. */
#[CoversClass(PlatformServiceProvider::class)]
#[UsesClass(ReleaseName::class)]
#[UsesClass(ReleaseVersion::class)]
#[UsesClass(CurrentTenant::class)]
#[UsesClass(TenantJobs::class)]
#[UsesClass(Tenancy::class)]
#[UsesClass(TenantPrefixes::class)]
#[UsesClass(TenantRegistry::class)]
#[UsesClass(OperationLog::class)]
#[UsesClass(JobTenant::class)]
#[UsesClass(Tenant::class)]
#[UsesClass(TenantSettings::class)]
#[UsesClass(RegionalSettings::class)]
#[UsesClass(AuditTable::class)]
#[UsesClass(AuditContext::class)]
#[UsesClass(JobAttempts::class)]
#[UsesClass(FrozenClock::class)]
#[UsesClass(Drain::class)]
#[UsesClass(OutboxRelay::class)]
#[UsesClass(OutboxTable::class)]
#[UsesClass(ScheduleStep::class)]
#[UsesClass(ScheduledTasks::class)]
#[UsesClass(ScheduleRuns::class)]
#[UsesClass(AuditRetention::class)]
#[UsesClass(DrainAddress::class)]
#[UsesClass(DrainAfterResponse::class)]
#[UsesClass(TenantDatabaseQueue::class)]
#[UsesClass(TenantQueueConnector::class)]
#[UsesClass(ProvisionDatabaseCommand::class)]
#[UsesClass(AccountsServiceProvider::class)]
#[UsesClass(PeopleServiceProvider::class)]
#[UsesClass(RegistrationServiceProvider::class)]
#[UsesClass(ListsServiceProvider::class)]
#[UsesClass(CommunicationServiceProvider::class)]
#[UsesClass(DigestTask::class)]
#[UsesClass(NoticeRetention::class)]
#[UsesClass(PostArchiving::class)]
#[UsesClass(NoticeScheduleSettings::class)]
#[UsesClass(SchedulingServiceProvider::class)]
#[Requirement('NFR-OPS-011')]
#[UsesClass(HttpServiceProvider::class)]
#[UsesClass(ExportFiles::class)]
#[UsesClass(ExportRetention::class)]
#[UsesClass(ExportSettings::class)]
#[UsesClass(MetricsServiceProvider::class)]
final class PlatformServiceProviderTest extends TestCase
{
    public function test_the_release_name_is_read_from_the_application_root_once(): void
    {
        $name = $this->app->make(ReleaseName::class);

        self::assertSame('development', $name->current());
        self::assertSame($name, $this->app->make(ReleaseName::class));
    }

    public function test_the_release_version_is_read_from_the_application_root_once(): void
    {
        $version = $this->app->make(ReleaseVersion::class);

        self::assertSame('development', $version->current());
        self::assertSame($version, $this->app->make(ReleaseVersion::class));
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
        self::assertSame(Drain::BACKOFF, $queue->payloadFor(new RecordPlatformWork)['backoff'], 'growing delays by default (NFR-OPS-003)');
        self::assertSame('10', $queue->payloadFor(new WaitsItsOwnTime)['backoff'], 'a job keeps its own delays');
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
        $job->method('resolveName')->willReturn(RecordPlatformWork::class);
        $events = $this->app->make(Dispatcher::class);
        // A failed attempt is recorded centrally; here in a table of its own.
        $attempts = new SQLiteConnection(new PDO('sqlite::memory:'));
        $attempts->getSchemaBuilder()->create(JobAttempts::TABLE, static function (Blueprint $table): void {
            foreach (['tenant_id', 'job_uuid', 'job', 'attempt', 'error_class', 'error_message', 'occurred_at'] as $column) {
                $table->string($column)->nullable();
            }
        });
        $this->app->instance(JobAttempts::class, new JobAttempts($attempts, new FrozenClock(new DateTimeImmutable('2026-12-07T08:00:00Z'))));

        $events->dispatch(new JobProcessing('database', $job));
        self::assertNull($current->find(), 'Platform work runs without a tenant.');

        $events->dispatch($end($job));
        self::assertSame($tenant, $current->find());
        self::assertSame($end($job) instanceof JobExceptionOccurred ? 1 : 0, $attempts->table(JobAttempts::TABLE)->count());
    }

    /** @return iterable<string, array{class-string}> */
    public static function drainServices(): iterable
    {
        foreach ([JobAttempts::class, Drain::class, DrainAfterResponse::class, DrainAddress::class, OutboxTable::class] as $class) {
            yield class_basename($class) => [$class];
        }
    }

    /** @param class-string $class */
    #[DataProvider('drainServices')]
    #[Requirement('NFR-OPS-006')]
    public function test_each_drain_service_exists_once_per_process(string $class): void
    {
        self::assertInstanceOf($class, $this->app->make($class));
        self::assertSame($this->app->make($class), $this->app->make($class));
    }

    #[Requirement('NFR-OPS-007')]
    public function test_every_drain_relays_the_outboxes_first(): void
    {
        $steps = (new ReflectionProperty(Drain::class, 'steps'))->getValue($this->app->make(Drain::class));

        self::assertIsArray($steps);
        self::assertSame([OutboxRelay::class, ScheduleStep::class], array_map(static fn (object $step): string => $step::class, $steps));
        self::assertSame($this->app->make(OutboxTable::class), $this->app->make(Outbox::class));
    }

    #[Requirement('NFR-I18N-003')]
    public function test_the_regional_settings_are_one_service(): void
    {
        self::assertInstanceOf(RegionalSettings::class, $this->app->make(Regional::class));
        self::assertSame($this->app->make(RegionalSettings::class), $this->app->make(Regional::class));
    }

    #[Requirement('NFR-SEC-038')]
    public function test_the_audit_retention_is_a_scheduled_task(): void
    {
        $tasks = $this->app->make(ScheduledTasks::class);

        self::assertInstanceOf(AuditRetention::class, $tasks->find('audit.retention'));
        self::assertSame($tasks, $this->app->make(ScheduledTasks::class));
        self::assertSame($this->app->make(ScheduleRuns::class), $this->app->make(ScheduleRuns::class));
    }

    #[Requirement('NFR-OPS-006')]
    public function test_the_database_queue_is_a_queue_per_tenant(): void
    {
        self::assertInstanceOf(TenantDatabaseQueue::class, $this->app->make(QueueManager::class)->connection('database'));
    }

    public function test_the_drain_address_is_signed_by_the_application_key(): void
    {
        self::assertSame((new DrainAddress(config()->string('app.key')))->signature(), $this->app->make(DrainAddress::class)->signature());
    }

    #[Requirement('NFR-OPS-005')]
    public function test_a_job_out_of_attempts_is_logged_as_a_dead_letter(): void
    {
        $failer = $this->createMock(FailedJobProviderInterface::class);
        $job = $this->createStub(Job::class);
        $job->method('getQueue')->willReturn('t3');
        $job->method('getRawBody')->willReturn('{"uuid":"u"}');
        $error = new RuntimeException('failed');
        $failer->expects($this->once())->method('log')->with('database', 't3', '{"uuid":"u"}', $error);
        $this->app->instance('queue.failer', $failer);

        $this->app->make(Dispatcher::class)->dispatch(new JobFailed('database', $job, $error));
    }

    #[Requirement('NFR-OPS-006')]
    public function test_work_queued_on_the_database_asks_for_a_drain_after_the_response(): void
    {
        $wanted = static fn (DrainAfterResponse $drain): bool => (bool) (new ReflectionProperty(DrainAfterResponse::class, 'wanted'))->getValue($drain);
        $drain = $this->app->make(DrainAfterResponse::class);
        $events = $this->app->make(Dispatcher::class);

        $events->dispatch(new JobQueued('sync', null, 1, new RecordPlatformWork, '{}', null));
        self::assertFalse($wanted($drain));

        $events->dispatch(new JobQueued('database', 't3', 1, new RecordPlatformWork, '{}', null));
        self::assertTrue($wanted($drain));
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
