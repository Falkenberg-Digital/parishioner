<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Infrastructure\Database\ProvisionDatabaseCommand;
use App\Platform\Release\ReleaseName;
use App\Platform\Time\Clock;
use App\Platform\Time\SystemClock;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(ReleaseName::class, fn (): ReleaseName => new ReleaseName(base_path()));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ProvisionDatabaseCommand::class]);
        }
    }
}
