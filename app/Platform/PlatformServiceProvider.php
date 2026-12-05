<?php

declare(strict_types=1);

namespace App\Platform;

use App\Platform\Time\Clock;
use App\Platform\Time\SystemClock;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
    }
}
