<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Audit\AuditTrail;
use App\Platform\Infrastructure\Audit\AuditContext;
use App\Platform\Infrastructure\Audit\AuditTable;
use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\Infrastructure\Settings\TenantSettings;
use App\Platform\Infrastructure\Tenancy\CreateTenantCommand;
use App\Platform\Infrastructure\Tenancy\MigrateCommand;
use App\Platform\Infrastructure\Tenancy\OperationLog;
use App\Platform\Infrastructure\Tenancy\TenantJobs;
use App\Platform\Infrastructure\Tenancy\TenantRegistry;
use App\Platform\Infrastructure\Tenancy\TenantStatusCommand;
use App\Platform\Release\ReleaseName;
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
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(ReleaseName::class, fn (): ReleaseName => new ReleaseName(base_path()));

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

        // The audit trail (ADR-0035): who acts comes from the context of the process.
        $this->app->singleton(AuditContext::class);
        $this->app->singleton(AuditTable::class);
        $this->app->alias(AuditTable::class, AuditTrail::class);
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
        $events = $this->app->make(Dispatcher::class);
        $events->listen(JobProcessing::class, static fn (JobProcessing $event) => $jobs()->starting($event));
        $events->listen([JobProcessed::class, JobExceptionOccurred::class], static fn () => $jobs()->finished());

        if ($this->app->runningInConsole()) {
            $this->commands([
                ProvisionDatabaseCommand::class,
                MigrateCommand::class,
                CreateTenantCommand::class,
                TenantStatusCommand::class,
            ]);
        }
    }
}
