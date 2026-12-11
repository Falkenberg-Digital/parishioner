<?php

declare(strict_types=1);

namespace App\Modules\Metrics\Infrastructure;

use App\Modules\Metrics\Application\BookingTrends;
use App\Modules\Metrics\Application\Figures;
use App\Modules\Metrics\Contracts\Dashboard;
use Illuminate\Support\ServiceProvider;

/** The Metrics module (ADR-0014, ADR-0108): the key figures of the moment for every account. */
final class MetricsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BookingTrends::class);
        $this->app->singleton(Figures::class);
        $this->app->alias(Figures::class, Dashboard::class);
    }
}
