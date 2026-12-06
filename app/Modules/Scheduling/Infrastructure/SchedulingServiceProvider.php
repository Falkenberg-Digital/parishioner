<?php

declare(strict_types=1);

namespace App\Modules\Scheduling\Infrastructure;

use App\Modules\Scheduling\Contracts\ResourceCatalog;
use Illuminate\Support\ServiceProvider;

/** The Scheduling module (ADR-0014): the resource catalog first (ADR-0047), bookings later in phase P2. */
final class SchedulingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ResourceCatalog::class, ResourceTable::class);
    }
}
