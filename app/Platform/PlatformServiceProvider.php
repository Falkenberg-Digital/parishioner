<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Audit\AuditTrail;
use App\Platform\Export\ExportRetention;
use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Infrastructure\Audit\AuditRetention;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\Infrastructure\Localisation\TranslationTable;
use App\Platform\Infrastructure\Outbox\OutboxRelay;
use App\Platform\Infrastructure\Outbox\OutboxTable;
use App\Platform\Infrastructure\Queue\DeadLettersCommand;
use App\Platform\Infrastructure\Queue\Drain;
use App\Platform\Infrastructure\Queue\DrainAddress;
use App\Platform\Infrastructure\Queue\DrainAfterResponse;
use App\Platform\Infrastructure\Queue\DrainCommand;
use App\Platform\Infrastructure\Queue\JobAttempts;
use App\Platform\Infrastructure\Queue\TenantQueueConnector;
use App\Platform\Infrastructure\Schedule\ScheduledTasks;
use App\Platform\Infrastructure\Schedule\ScheduleRuns;
use App\Platform\Infrastructure\Schedule\ScheduleStep;
use App\Platform\Infrastructure\Settings\RegionalSettings;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\CreateTenantCommand;
use App\Platform\Infrastructure\Tenancy\MigrateCommand;
use App\Platform\Infrastructure\Tenancy\OperationLog;
use App\Platform\Infrastructure\Tenancy\TenantJobs;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Infrastructure\Tenancy\TenantStatusCommand;
use App\Platform\Localisation\ContentTranslations;
use App\Platform\Localisation\Regional;
use App\Platform\Localisation\TranslatableFields;
use App\Platform\Outbox\Outbox;
use App\Platform\Release\ReleaseName;
use App\Platform\Release\ReleaseVersion;
use App\Platform\Tenancy\CurrentTenant;
use App\Platform\Tenancy\JobTenant;
use App\Platform\Tenancy\TenantPrefixes;
use App\Platform\Time\Clock;
use App\Platform\Time\SystemClock;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Queue;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(ReleaseName::class, fn (): ReleaseName => new ReleaseName(base_path()));
        $this->app->singleton(ReleaseVersion::class, fn (): ReleaseVersion => new ReleaseVersion(base_path()));

        // Tenancy (ADR-0031): one current tenant per request or job, the registry and the operation
        // records in the central database.
        $this->app->singleton(CurrentTenant::class);
        $this->app->singleton(TenantJobs::class);
        $this->app->singleton(TenantPrefixes::class, fn (): TenantPrefixes => new TenantPrefixes(
            config()->string('cache.prefix'),
            storage_path('app'),
        ));
        $this->app->singleton(TenantRegistry::class, fn (): TenantRegistry => new TenantRegistry(
            $this->app->make(DatabaseManager::class)->connection('central'),
            $this->app->make(StringEncrypter::class),
        ));
        $this->app->singleton(TenantSettings::class);
        // Languages, region and time zone of the tenant (ADR-0038).
        $this->app->singleton(RegionalSettings::class);
        // Translations of user-entered text, and the register modules add their fields to (ADR-0060).
        $this->app->singleton(TranslatableFields::class);
        $this->app->singleton(ContentTranslations::class, TranslationTable::class);
        $this->app->alias(RegionalSettings::class, Regional::class);

        // The audit trail (ADR-0035): who acts comes from the context of the process.
        $this->app->singleton(AuditContext::class);
        $this->app->singleton(AuditTable::class);
        $this->app->alias(AuditTable::class, AuditTrail::class);
        // Background work without a worker process (ADR-0020, ADR-0036).
        $this->app->singleton(JobAttempts::class, fn (): JobAttempts => new JobAttempts(
            $this->app->make(DatabaseManager::class)->connection('central'),
            $this->app->make(Clock::class),
        ));
        $this->app->singleton(Drain::class, function (): Drain {
            $drain = new Drain(
                $this->app->make(DatabaseManager::class)->connection('central'),
                $this->app->make('queue.worker'),
                $this->app->make(Clock::class),
                'database',
                config()->string('queue.connections.database.table'),
                config()->integer('queue.connections.database.retry_after'),
                $this->app->make(AuditContext::class),
            );
            // Every drain relays the outboxes, then queues the due tasks (ADR-0036 item 2).
            $drain->before($this->app->make(OutboxRelay::class));
            $drain->before($this->app->make(ScheduleStep::class));

            return $drain;
        });
        $this->app->singleton(DrainAfterResponse::class, fn (): DrainAfterResponse => new DrainAfterResponse(fn (): Drain => $this->app->make(Drain::class)));
        // The outbox of the current tenant (ADR-0036 items 4 and 5).
        $this->app->singleton(OutboxTable::class);
        $this->app->alias(OutboxTable::class, Outbox::class);
        // Scheduled tasks, run per tenant when due (ADR-0036 item 6); the audit retention is the first (item 8).
        $this->app->singleton(ScheduleRuns::class, fn (): ScheduleRuns => new ScheduleRuns(
            $this->app->make(DatabaseManager::class)->connection('central'),
            $this->app->make(Clock::class),
        ));
        $this->app->tag([AuditRetention::class, ExportRetention::class], ScheduledTasks::TAG);
        $this->app->singleton(ScheduledTasks::class, fn (): ScheduledTasks => new ScheduledTasks($this->app->tagged(ScheduledTasks::TAG)));
        $this->app->singleton(DrainAddress::class, fn (): DrainAddress => new DrainAddress(config()->string('app.key')));
        $this->app->singleton(OperationLog::class, fn (): OperationLog => new OperationLog(
            $this->app->make(DatabaseManager::class)->connection('central'),
            $this->app->make(Clock::class),
        ));
    }

    public function boot(): void
    {
        // Dates are immutable, and destructive database commands are refused in production.
        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands($this->app->environment('production'));

        // Jobs carry their tenant (ADR-0031 item 7); TenantJobs is built only when a job is queued or run.
        $jobs = fn (): TenantJobs => $this->app->make(TenantJobs::class);
        Queue::createPayloadUsing(static fn (): array => JobTenant::payload($jobs()->current->find()));
        // Growing delays between attempts, unless the job sets its own (ADR-0036 item 3).
        Queue::createPayloadUsing(static fn (?string $connection, ?string $queue, array $payload): array => ($payload['backoff'] ?? null) === null ? ['backoff' => Drain::BACKOFF] : []);
        $events = $this->app->make(Dispatcher::class);
        $events->listen(JobProcessing::class, static fn (JobProcessing $event) => $jobs()->starting($event));
        $events->listen([JobProcessed::class, JobExceptionOccurred::class], static fn () => $jobs()->finished());

        // A queue per tenant, every failed attempt recorded, a drain after a response that queued work (ADR-0036).
        $queues = $this->app->make(QueueManager::class);
        $queues->addConnector('database', fn (): TenantQueueConnector => new TenantQueueConnector(
            $this->app->make(DatabaseManager::class),
            $this->app->make(CurrentTenant::class),
        ));
        $events->listen(JobExceptionOccurred::class, fn (JobExceptionOccurred $event) => $this->app->make(JobAttempts::class)->failed($event));
        // The dead letter (NFR-OPS-005): what `queue:work` would log, logged for the drain.
        $events->listen(JobFailed::class, fn (JobFailed $event) => $this->app->make('queue.failer')->log($event->connectionName, $event->job->getQueue(), $event->job->getRawBody(), $event->exception));
        $events->listen(JobQueued::class, fn (JobQueued $event) => $event->connectionName === 'database' ? $this->app->make(DrainAfterResponse::class)->want() : null);

        if ($this->app->runningInConsole()) {
            $this->commands([
                ProvisionDatabaseCommand::class,
                MigrateCommand::class,
                CreateTenantCommand::class,
                TenantStatusCommand::class,
                DrainCommand::class,
                DeadLettersCommand::class,
            ]);
        }
    }
}
